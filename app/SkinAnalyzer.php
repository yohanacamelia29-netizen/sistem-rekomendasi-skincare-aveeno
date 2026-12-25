<?php
class SkinAnalyzer
{
    /**
     * Measure only what can reasonably be observed in a guided selfie:
     * visible redness, unevenness, surface texture and specular shine.
     * Skin type and sensitivity are confirmed separately by the user.
     */
    public static function measure(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        if (!$info) {
            json_error('We could not read that image. Please take a new photo.', 422);
        }
        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w < 180 || $h < 180) {
            json_error('The photo is too small. Please use a clearer, larger photo.', 422);
        }
        if ($w > 8000 || $h > 8000) {
            json_error('The photo dimensions are too large.', 422);
        }
        $mime = $info['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            json_error('Please use a JPG, PNG or WEBP photo.', 422);
        }
        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            json_error('The image file appears to be damaged. Please try another photo.', 422);
        }

        // Normalise to a compact truecolour canvas for fast, stable statistics.
        $maxW = 420;
        $scale = min(1.0, $maxW / $w);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $im = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($im, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        aveeno_free_image($src);

        // Face guide ROI — the camera overlay tells the user to centre their face here.
        $rx0 = (int) floor($nw * 0.27);
        $rx1 = (int) ceil($nw * 0.73) - 1;
        $ry0 = (int) floor($nh * 0.20);
        $ry1 = (int) ceil($nh * 0.80) - 1;
        $rw = max(1, $rx1 - $rx0 + 1);
        $rh = max(1, $ry1 - $ry0 + 1);
        $grid = 6;
        $cellSumL = array_fill(0, $grid * $grid, 0.0);
        $cellSumR = array_fill(0, $grid * $grid, 0.0);
        $cellN = array_fill(0, $grid * $grid, 0);

        $n = 0;
        $sumL = 0.0;
        $sumL2 = 0.0;
        $sumRed = 0.0;
        $sumRedAbs = 0.0;
        $shineCount = 0;
        $gradSum = 0.0;
        $gradN = 0;

        // Cache luminance and a soft skin-region mask (excludes hair, clothes and neutral background).
        $lum = [];
        $mask = [];
        for ($y = $ry0; $y <= $ry1; $y++) {
            $rowL = [];
            $rowM = [];
            for ($x = $rx0; $x <= $rx1; $x++) {
                $c = imagecolorat($im, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $l = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $red = $r - ($g + $b) / 2.0;
                $mx = max($r, $g, $b);
                $mn = min($r, $g, $b);
                $sat = $mx > 0 ? ($mx - $mn) / $mx : 0.0;
                $isSkin = ($l > 42 && $l < 246 && $r > 66 && $g > 34 && $b > 18
                    && ($r - $g) > 9 && ($r - $g) < 95 && ($r - $b) > 14 && $sat > 0.09);

                $rowL[] = $l;
                $rowM[] = $isSkin;
                if (!$isSkin) {
                    continue;
                }

                $n++;
                $sumL += $l;
                $sumL2 += $l * $l;
                $sumRedAbs += $red;
                $sumRed += $red;
                if ($l >= 198 && $sat <= 0.32) {
                    $shineCount++;
                }

                $gx = min($grid - 1, (int) (($x - $rx0) / $rw * $grid));
                $gy = min($grid - 1, (int) (($y - $ry0) / $rh * $grid));
                $gi = $gy * $grid + $gx;
                $cellSumL[$gi] += $l;
                $cellSumR[$gi] += $red;
                $cellN[$gi]++;
            }
            $lum[$y - $ry0] = $rowL;
            $mask[$y - $ry0] = $rowM;
        }
        aveeno_free_image($im);

        $roiTotal = $rw * $rh;
        if ($n < 600 || $n < $roiTotal * 0.12) {
            json_error('We could not find enough of your face in the photo. Centre your face inside the guide, use soft even light and try again.', 422);
        }

        for ($y = 0; $y < $rh; $y++) {
            for ($x = 0; $x < $rw; $x++) {
                if (!$mask[$y][$x]) continue;
                $l = $lum[$y][$x];
                if ($x + 1 < $rw && $mask[$y][$x + 1]) {
                    $gradSum += abs($l - $lum[$y][$x + 1]);
                    $gradN++;
                }
                if ($y + 1 < $rh && $mask[$y + 1][$x]) {
                    $gradSum += abs($l - $lum[$y + 1][$x]);
                    $gradN++;
                }
            }
        }

        $meanL = $sumL / $n;
        $varL = max(0.0, $sumL2 / $n - $meanL * $meanL);
        $stdL = sqrt($varL);
        $meanRed = $sumRed / $n;
        $meanGrad = $gradN ? $gradSum / $gradN : 0.0;
        $skinCoverage = $n / max(1, $roiTotal);

        // Dispersion of local grid means: a practical proxy for uneven-looking tone.
        $blockL = [];
        $blockR = [];
        for ($i = 0; $i < $grid * $grid; $i++) {
            if ($cellN[$i] >= 12) {
                $blockL[] = $cellSumL[$i] / $cellN[$i];
                $blockR[] = $cellSumR[$i] / $cellN[$i];
            }
        }
        $stdBlockL = self::std($blockL);
        $stdBlockR = self::std($blockR);

        // Brightness-stabilised redness: dim photos should not be read as "more red".
        $redAdj = $meanRed * min(1.0, $meanL / 160.0);
        $redness = clamp_num(($redAdj - 25.0) / 75.0 * 100.0, 0, 100);
        $unevenness = clamp_num(($stdBlockL * 1.35 + $stdBlockR * 1.35) * 1.55 - 20.0, 0, 100);
        $texture = clamp_num(($meanGrad - 2.2) / 9.0 * 100.0, 0, 100);
        $shinePct = $shineCount / $n * 100.0;
        $shine = clamp_num(($shinePct - 2.0) * 6.0, 0, 100);

        $flags = [];
        if ($meanL < 80) {
            $flags[] = 'too_dark';
        }
        if ($meanL > 205) {
            $flags[] = 'too_bright';
        }
        if ($meanGrad < 1.1 || $stdL < 9) {
            $flags[] = 'low_detail';
        }
        if ($skinCoverage < 0.28) {
            $flags[] = 'partial_face';
        }
        $confidence = 88;
        foreach ($flags as $flag) {
            if ($flag === 'too_dark') $confidence -= 18;
            if ($flag === 'too_bright') $confidence -= 16;
            if ($flag === 'low_detail') $confidence -= 15;
            if ($flag === 'partial_face') $confidence -= 10;
        }
        $confidence = (int) clamp_num($confidence, 35, 92);

        return [
            'redness' => (int) round($redness),
            'unevenness' => (int) round($unevenness),
            'texture' => (int) round($texture),
            'shine' => (int) round($shine),
            'brightness' => (int) round($meanL),
            'mesh' => [
                'mean_redness_raw' => round($meanRed, 2),
                'luminance_std' => round($stdL, 2),
                'grid_std_luminance' => round($stdBlockL, 2),
                'grid_std_redness' => round($stdBlockR, 2),
                'edge_gradient' => round($meanGrad, 3),
                'highlight_pct' => round($shinePct, 2),
                'pixels' => $n,
            ],
            'quality' => [
                'ok' => count($flags) === 0,
                'flags' => $flags,
                'confidence' => $confidence,
            ],
        ];
    }

    private static function std(array $values): float
    {
        $count = count($values);
        if ($count === 0) {
            return 0.0;
        }
        $mean = array_sum($values) / $count;
        $sum = 0.0;
        foreach ($values as $v) {
            $sum += ($v - $mean) * ($v - $mean);
        }
        return sqrt($sum / $count);
    }

    /**
     * Combine visual metrics, the user's confirmed profile and optional external AI observations
     * into the persisted analysis result.
     */
    public static function buildResult(array $metrics, array $profile, array $ai = [], string $engine = 'local-vision-v1'): array
    {
        // Blend optional model estimates with local measurements; measurements always stay anchored.
        if (!empty($ai['used']) && !empty($ai['metrics']) && is_array($ai['metrics'])) {
            foreach (['redness', 'unevenness', 'texture', 'shine'] as $key) {
                if (isset($ai['metrics'][$key]) && is_numeric($ai['metrics'][$key])) {
                    $aiVal = clamp_num((float) $ai['metrics'][$key], 0, 100);
                    $metrics[$key] = (int) round($metrics[$key] * 0.6 + $aiVal * 0.4);
                }
            }
        }

        $lang = I18n::valid($profile['language'] ?? I18n::current());
        $skinType = $profile['skin_type'];
        $sensitivity = $profile['sensitivity'];
        $userConcerns = $profile['concerns'] ?? [];
        $allergies = trim((string) ($profile['allergies'] ?? ''));
        $irritation = trim((string) ($profile['irritation_history'] ?? ''));

        $effective = $userConcerns;
        $derived = [];
        if ($metrics['redness'] >= 55) {
            $derived[] = 'redness';
            $effective[] = 'redness';
        }
        if ($metrics['unevenness'] >= 48) {
            $derived[] = 'uneven_tone';
            $effective[] = 'uneven_tone';
        }
        if ($metrics['texture'] >= 58) {
            $derived[] = 'texture';
            $effective[] = 'texture';
        }
        if ($metrics['shine'] >= 52 && $skinType !== 'dry') {
            $derived[] = 'oiliness';
            $effective[] = 'oiliness';
        }
        $effective = array_values(array_unique($effective));

        // Transparent, additive health-score model (higher = more balanced-looking skin).
        $penalty = 0.0;
        $penalty += $metrics['redness'] * 0.14;
        $penalty += $metrics['unevenness'] * 0.09;
        $penalty += $metrics['texture'] * 0.10;
        $penalty += $metrics['shine'] * 0.06;
        $skinPenalty = ['normal' => 0.0, 'combination' => 1.5, 'oily' => 3.0, 'dry' => 3.5];
        $sensPenalty = ['low' => 0.0, 'moderate' => 3.0, 'high' => 7.0];
        $penalty += $skinPenalty[$skinType] ?? 1.5;
        $penalty += $sensPenalty[$sensitivity] ?? 3.0;
        $concernWeights = [
            'dryness' => 3.0, 'oiliness' => 2.0, 'acne' => 5.0, 'redness' => 4.0, 'uneven_tone' => 3.0,
            'dullness' => 2.0, 'texture' => 3.0, 'fine_lines' => 3.5, 'eye_area' => 1.0,
        ];
        foreach ($userConcerns as $c) {
            $penalty += $concernWeights[$c] ?? 0.0;
        }
        if ($irritation !== '') {
            $penalty += 3.0;
        }
        // Low-quality photos add a small uncertainty margin rather than an inflated score.
        if (empty($metrics['quality']['ok'])) {
            $penalty += 2.0;
        }
        $score = (int) round(clamp_num(98.0 - $penalty, 42, 97));
        if ($score >= 88) {
            $scoreCode = 'excellent';
        } elseif ($score >= 74) {
            $scoreCode = 'good';
        } elseif ($score >= 58) {
            $scoreCode = 'fair';
        } else {
            $scoreCode = 'needs_care';
        }
        $scoreLabel = I18n::t($lang, 'score.' . $scoreCode);

        // Hydration is not directly measurable from one photo; it is derived from the confirmed profile + texture cue.
        if (in_array('dryness', $effective, true) || $skinType === 'dry') {
            $hydration = ['status' => 'low', 'label' => I18n::t($lang, 'hydration.low')];
        } elseif ($skinType === 'oily' && !in_array('dryness', $effective, true)) {
            $hydration = ['status' => 'balanced', 'label' => I18n::t($lang, 'hydration.balanced')];
        } elseif ($metrics['texture'] >= 58 || $sensitivity === 'high' || in_array('dehydration', $effective, true)) {
            $hydration = ['status' => 'needs_support', 'label' => I18n::t($lang, 'hydration.needs_support')];
        } else {
            $hydration = ['status' => 'balanced', 'label' => I18n::t($lang, 'hydration.balanced')];
        }

        $unevenIndicated = in_array('uneven_tone', $effective, true);

        $items = [];
        $items[] = ['key' => 'hydration', 'label' => I18n::t($lang, 'result.hydration') . ' · ' . $hydration['label'], 'source' => 'profile'];
        $items[] = ['key' => 'sensitivity', 'label' => I18n::t($lang, 'result.sensitivity') . ' · ' . sensitivity_label($sensitivity, $lang), 'source' => 'profile'];
        if ($unevenIndicated) {
            $items[] = ['key' => 'uneven_tone', 'label' => I18n::t($lang, 'concern.uneven_tone'), 'source' => in_array('uneven_tone', $userConcerns, true) ? 'profile' : 'photo'];
        }
        $priority = ['redness', 'acne', 'dryness', 'oiliness', 'texture', 'fine_lines', 'dullness', 'eye_area'];
        foreach ($priority as $c) {
            if (count($items) >= 4) break;
            if (in_array($c, $effective, true)) {
                $items[] = ['key' => $c, 'label' => concern_label($c, $lang), 'source' => in_array($c, $userConcerns, true) ? 'profile' : 'photo'];
            }
        }
        if (count($items) < 3) {
            $items[] = ['key' => 'barrier', 'label' => I18n::t($lang, 'concern.barrier'), 'source' => 'profile'];
        }

        $observations = [];
        if (!empty($ai['used']) && !empty($ai['observations']) && is_array($ai['observations'])) {
            foreach ($ai['observations'] as $obs) {
                if (is_string($obs) && trim($obs) !== '') {
                    $observations[] = trim($obs);
                }
            }
            $observations = array_slice($observations, 0, 4);
        }

        if (!empty($ai['used']) && !empty($ai['summary']) && is_string($ai['summary'])) {
            $insight = trim($ai['summary']);
        } else {
            $insight = self::localInsight($metrics, $profile, $hydration, $lang);
        }

        $qualityNote = null;
        if (in_array('too_dark', $metrics['quality']['flags'], true)) {
            $qualityNote = I18n::t($lang, 'quality.too_dark');
        } elseif (in_array('too_bright', $metrics['quality']['flags'], true)) {
            $qualityNote = I18n::t($lang, 'quality.too_bright');
        } elseif (in_array('low_detail', $metrics['quality']['flags'], true)) {
            $qualityNote = I18n::t($lang, 'quality.low_detail');
        } elseif (in_array('partial_face', $metrics['quality']['flags'], true)) {
            $qualityNote = I18n::t($lang, 'quality.partial_face');
        }

        return [
            'skin_health_score' => $score,
            'score_code' => $scoreCode,
            'score_label' => $scoreLabel,
            'skin_type' => $skinType,
            'skin_type_label' => skin_type_label($skinType, $lang),
            'sensitivity' => $sensitivity,
            'sensitivity_label' => sensitivity_label($sensitivity, $lang),
            'hydration' => $hydration,
            'uneven_tone_indicated' => $unevenIndicated,
            'concerns' => $items,
            'effective_concerns' => $effective,
            'photo_derived_concerns' => array_values(array_unique($derived)),
            'photo_metrics' => [
                'redness' => $metrics['redness'],
                'unevenness' => $metrics['unevenness'],
                'texture' => $metrics['texture'],
                'shine' => $metrics['shine'],
                'brightness' => $metrics['brightness'],
                'quality' => $metrics['quality'],
                'mesh' => $metrics['mesh'],
            ],
            'observations' => $observations,
            'insights' => $insight,
            'confidence' => (int) $metrics['quality']['confidence'],
            'photo_quality_note' => $qualityNote,
            'engine' => $engine,
            'ai_used' => !empty($ai['used']),
            'allergy_note_present' => $allergies !== '',
            'disclaimer' => 'Aveeno Skincare AI provides cosmetic observations and product education, not a medical diagnosis. Patch test new products and consult a dermatologist for persistent or severe skin concerns.',
            'generated_at' => now_iso(),
        ];
    }

    private static function localInsight(array $metrics, array $profile, array $hydration, string $lang): string
    {
        $red = $metrics['redness'];
        $uneven = $metrics['unevenness'];
        $tex = $metrics['texture'];
        $shine = $metrics['shine'];

        if ($red < 35) $redKey = 'insight.red.0';
        elseif ($red < 55) $redKey = 'insight.red.1';
        elseif ($red < 70) $redKey = 'insight.red.2';
        else $redKey = 'insight.red.3';

        if ($uneven < 35) $unevenKey = 'insight.uneven.0';
        elseif ($uneven < 50) $unevenKey = 'insight.uneven.1';
        else $unevenKey = 'insight.uneven.2';

        if ($tex < 36) $texKey = 'insight.texture.0';
        elseif ($tex < 56) $texKey = 'insight.texture.1';
        else $texKey = 'insight.texture.2';

        if ($shine < 24) $shineKey = 'insight.shine.0';
        elseif ($shine < 48) $shineKey = 'insight.shine.1';
        else $shineKey = 'insight.shine.2';

        $concerns = $profile['concerns'] ?? [];
        $has = function ($c) use ($concerns) {
            return in_array($c, $concerns, true);
        };
        if ($profile['sensitivity'] === 'high' || $has('redness') || $has('dryness')) {
            $focusKey = 'insight.focus.soothe';
        } elseif ($has('uneven_tone') || $has('dullness')) {
            $focusKey = 'insight.focus.brighten';
        } elseif ($has('acne') || $has('oiliness') || $profile['skin_type'] === 'oily') {
            $focusKey = 'insight.focus.oil';
        } elseif ($has('fine_lines') || $has('eye_area')) {
            $focusKey = 'insight.focus.firm';
        } elseif ($has('texture')) {
            $focusKey = 'insight.focus.texture';
        } else {
            $focusKey = 'insight.focus.default';
        }

        $first = I18n::t($lang, 'insight.first', [
            'red' => I18n::t($lang, $redKey),
            'texture' => I18n::t($lang, $texKey),
            'uneven' => I18n::t($lang, $unevenKey),
            'shine' => I18n::t($lang, $shineKey),
        ]);
        $second = I18n::t($lang, 'insight.second', [
            'skin' => I18n::t($lang, 'skin_lower.' . $profile['skin_type']),
            'sensitivity' => I18n::t($lang, 'sensitivity_lower.' . $profile['sensitivity']),
            'focus' => I18n::t($lang, $focusKey),
        ]);
        $third = $hydration['status'] === 'low' ? ' ' . I18n::t($lang, 'insight.third_low') : '';
        return $first . ' ' . $second . $third;
    }
}
