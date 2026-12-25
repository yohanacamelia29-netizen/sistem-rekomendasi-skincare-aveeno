<?php
class RecommendationEngine
{
    /**
     * Map free-text allergy notes to the actives/ingredients they refer to.
     */
    public static function allergyKeywords(): array
    {
        return [
            'salicylic_acid' => ['salicylic', 'salicylate', 'bha', 'asam salisilat'],
            'vitamin_c' => ['vitamin c', 'ascorb', 'vit c', 'vitamin cg'],
            'niacinamide' => ['niacinamide', 'nicotinamide'],
            'uv_filters' => ['avobenzone', 'homosalate', 'octisalate', 'octocrylene', 'chemical sunscreen', 'uv filter', 'sunscreen', 'tabir surya'],
            'soy' => ['soy', 'soybean', 'kedelai'],
            'oat' => ['oat', 'avena', 'gandum oat'],
            'feverfew' => ['feverfew'],
            'dimethicone' => ['dimethicone', 'silicone'],
            'glycerin' => ['glycerin', 'gliserin'],
            'salicylate' => ['salicylate'],
        ];
    }

    /**
     * Returns human-readable allergen conflicts for a product, or [] when none are found.
     */
    public static function allergyConflicts(array $product, array $profile): array
    {
        $text = mb_strtolower(trim((string) ($profile['allergies'] ?? '')));
        if ($text === '') {
            return [];
        }
        $conflicts = [];
        $keywords = self::allergyKeywords();
        $tags = $product['active_tags'] ?? [];
        foreach ($keywords as $tag => $words) {
            if ($tag === 'salicylate') continue;
            foreach ($words as $word) {
                if (mb_strpos($text, $word) === false) continue;
                if ($tag === 'salicylic_acid' && in_array('salicylic_acid', $tags, true)) {
                    $conflicts[] = 'Salicylic Acid';
                    break;
                }
                if ($tag === 'vitamin_c' && in_array('vitamin_c', $tags, true)) {
                    $conflicts[] = 'Vitamin C derivatives';
                    break;
                }
                if ($tag === 'niacinamide' && in_array('niacinamide', $tags, true)) {
                    $conflicts[] = 'Niacinamide';
                    break;
                }
                if ($tag === 'uv_filters' && in_array('uv_filters', $tags, true)) {
                    $conflicts[] = 'UV filters (avobenzone / homosalate / octisalate / octocrylene)';
                    break;
                }
                if ($tag === 'soy' && in_array('soy', $tags, true)) {
                    $conflicts[] = 'Soy';
                    break;
                }
                if ($tag === 'oat' && in_array('oat', $tags, true)) {
                    $conflicts[] = 'Oat';
                    break;
                }
                if ($tag === 'feverfew' && in_array('feverfew', $tags, true)) {
                    $conflicts[] = 'Feverfew';
                    break;
                }
                if ($tag === 'dimethicone' && in_array('dimethicone', $tags, true)) {
                    $conflicts[] = 'Dimethicone';
                    break;
                }
                if ($tag === 'glycerin' && in_array('glycerin', $tags, true)) {
                    $conflicts[] = 'Glycerin';
                    break;
                }
            }
        }
        return array_values(array_unique($conflicts));
    }

    public static function hasTag(array $product, string $tag): bool
    {
        return in_array($tag, $product['active_tags'] ?? [], true);
    }

    private static function role(array $product, string $tag): bool
    {
        return in_array($tag, $product['role_tags'] ?? [], true);
    }

    /**
     * Raw suitability score (not the displayed match percentage).
     */
    public static function rawScore(array $product, array $profile, array $result, float $extra = 0.0): float
    {
        $skinType = $profile['skin_type'];
        $sensitivity = $profile['sensitivity'];
        $effective = $result['effective_concerns'] ?? ($profile['concerns'] ?? []);
        $metrics = $result['photo_metrics'] ?? [];
        $fit = (float) ($product['skin_fit'][$skinType] ?? 0);
        $raw = 42.0 + $fit;

        $matched = array_intersect($product['helps'], $effective);
        $raw += min(4, count($matched)) * 6.0;

        $harsh = self::hasTag($product, 'salicylic_acid') || self::hasTag($product, 'physical_exfoliant');
        if ($sensitivity === 'high') {
            if ($harsh) {
                $raw -= 22;
            } elseif (self::hasTag($product, 'vitamin_c')) {
                $raw -= 10;
            } else {
                $raw += 6;
            }
        } elseif ($sensitivity === 'moderate' && $harsh) {
            $raw -= 6;
        }

        $redness = (int) ($metrics['redness'] ?? 0);
        $uneven = (int) ($metrics['unevenness'] ?? 0);
        $texture = (int) ($metrics['texture'] ?? 0);
        $shine = (int) ($metrics['shine'] ?? 0);
        if ($redness >= 55 && in_array('redness', $product['helps'], true)) $raw += 5;
        if ($uneven >= 45 && (in_array('uneven_tone', $product['helps'], true) || in_array('dullness', $product['helps'], true))) $raw += 5;
        if ($texture >= 58 && in_array('texture', $product['helps'], true) && !$harsh) $raw += 3;
        if ($shine >= 52) {
            if (self::role($product, 'moisturizer_gel')) $raw += 5;
            if (in_array('oiliness', $product['helps'], true)) $raw += 2;
        }
        if (trim((string) ($profile['irritation_history'] ?? '')) !== '' && ($harsh || self::hasTag($product, 'vitamin_c'))) {
            $raw -= 7;
        }
        if (self::allergyConflicts($product, $profile)) {
            $raw -= 1000;
        }
        return $raw + $extra;
    }

    private static function bestForRole(string $tag, array $products, array $profile, array $result, array $extra = [], array $exclude = []): ?array
    {
        $best = null;
        foreach ($products as $id => $product) {
            if (in_array($id, $exclude, true) || !self::role($product, $tag)) continue;
            if (self::allergyConflicts($product, $profile)) continue;
            $bonus = isset($extra[$id]) ? (float) $extra[$id] : 0.0;
            $score = self::rawScore($product, $profile, $result, $bonus);
            if ($best === null || $score > $best['raw']) {
                $best = ['id' => $id, 'product' => $product, 'raw' => $score];
            }
        }
        return $best;
    }

    /**
     * Build a focused set of products (never the whole catalogue), with role, match score,
     * explanations and cautions.
     */
    public static function generate(array $profile, array $result): array
    {
        I18n::setCurrent($profile['language'] ?? I18n::current());
        $products = all_products();
        $skinType = $profile['skin_type'];
        $sensitivity = $profile['sensitivity'];
        $effective = $result['effective_concerns'] ?? [];
        $metrics = $result['photo_metrics'] ?? [];
        $has = function ($c) use ($effective) {
            return in_array($c, $effective, true);
        };

        $selected = []; // productId => ['role'=>..., 'raw'=>...]
        $add = function ($pick, string $role) use (&$selected) {
            if ($pick === null) return;
            $id = (int) $pick['id'];
            if (!isset($selected[$id])) {
                $selected[$id] = ['role' => $role, 'raw' => $pick['raw']];
            }
        };

        // 1) Gentle base cleanser.
        $cleanserExtras = [];
        if ($has('dullness') || $has('uneven_tone')) $cleanserExtras[7] = 8;
        if ($has('dryness') || $sensitivity === 'high' || $has('redness')) {
            $cleanserExtras[1] = ($cleanserExtras[1] ?? 0) + 6;
            $cleanserExtras[13] = ($cleanserExtras[13] ?? 0) + 5;
        }
        if ($skinType === 'oily') $cleanserExtras[7] = ($cleanserExtras[7] ?? 0) + 4;
        $baseCleanser = self::bestForRole('cleanser_base', $products, $profile, $result, $cleanserExtras, [8]);
        $add($baseCleanser, 'cleanser_base');

        // 2) Optional salicylic acid cleanser for blemish-prone, tolerant skin.
        $needAcneCleanser = !$has('dryness') && $sensitivity !== 'high' && (
            $has('acne') || ($skinType === 'oily' && ($has('oiliness') || (int) ($metrics['shine'] ?? 0) >= 50))
        );
        if ($needAcneCleanser && $sensitivity === 'moderate' && !$has('acne')) {
            // moderate sensitivity without blemishes: keep the gentler base cleanser only
            $needAcneCleanser = false;
        }
        if ($needAcneCleanser) {
            $add(self::bestForRole('cleanser_acne', $products, $profile, $result, [], $baseCleanser ? [$baseCleanser['id']] : []), 'cleanser_acne');
        }
        $hasAcneCleanser = $needAcneCleanser && self::roleSelected($selected, $products, 'cleanser_acne');

        // 3) Serums — at most two, chosen by need.
        $needAge = $has('fine_lines') || $has('eye_area');
        $needBright = $has('uneven_tone') || $has('dullness') || (int) ($metrics['unevenness'] ?? 0) >= 45;
        $needSoothe = $has('redness') || $has('dryness') || $sensitivity === 'high' || (int) ($metrics['redness'] ?? 0) >= 55 || $has('texture');
        $serumRoles = [];
        if ($needAge) $serumRoles[] = 'serum_age';
        if ($needBright) $serumRoles[] = 'serum_bright';
        if ($needSoothe && count($serumRoles) < 2) $serumRoles[] = 'serum_soothe';
        if (!$serumRoles) $serumRoles[] = 'serum_soothe';
        if ($needBright && !$needAge && $sensitivity === 'high') $serumRoles = ['serum_soothe'];
        if ($needAge && $needBright && $sensitivity === 'high') $serumRoles = ['serum_age', 'serum_soothe'];
        $serumExtras = [];
        if ($has('dryness') || $has('redness') || $sensitivity === 'high') $serumExtras[2] = 8;
        foreach ($serumRoles as $tag) {
            $pick = self::bestForRole($tag, $products, $profile, $result, $serumExtras, array_keys($selected));
            if ($pick !== null) {
                $selected[(int) $pick['id']] = ['role' => $tag, 'raw' => $pick['raw']];
            }
        }

        // 4) Eye gel when the eye area or fine lines are a concern.
        if ($has('eye_area') || $has('fine_lines')) {
            $pick = self::bestForRole('eye', $products, $profile, $result, [], array_keys($selected));
            if ($pick !== null) $selected[(int) $pick['id']] = ['role' => 'eye', 'raw' => $pick['raw']];
        }

        // 5) Day moisturiser (non-SPF) and a separate sunscreen.
        $amExtras = [];
        if ($skinType === 'oily' || $skinType === 'combination' || (int) ($metrics['shine'] ?? 0) >= 52) $amExtras[3] = 8;
        if ($skinType === 'dry' || $has('dryness') || $sensitivity === 'high') {
            $amExtras[4] = 6;
            $amExtras[14] = 8;
        }
        if ($has('redness')) $amExtras[4] = ($amExtras[4] ?? 0) + 8;
        $amMoist = self::bestForRole('moisturizer_am', $products, $profile, $result, $amExtras, array_keys($selected));
        $add($amMoist, 'moisturizer_am');

        $spfExtras = [];
        if ($sensitivity === 'high' || $skinType === 'dry' || $has('redness')) $spfExtras[15] = 8;
        if ($skinType === 'oily' || $skinType === 'combination' || $skinType === 'normal') $spfExtras[11] = 5;
        if ((int) ($metrics['shine'] ?? 0) >= 55 && $skinType === 'oily') $spfExtras[11] = ($spfExtras[11] ?? 0) + 5;
        $spf = self::bestForRole('spf', $products, $profile, $result, $spfExtras, array_keys($selected));
        $add($spf, 'spf');

        // 6) Night moisturiser — reuse the day moisturiser when it is already the best option.
        $pmExtras = [];
        $toneOrAging = $has('uneven_tone') || $has('dullness') || $has('fine_lines');
        if ($toneOrAging && $skinType !== 'oily') $pmExtras[12] = 10;
        if ($has('redness') || $has('dryness')) $pmExtras[4] = ($pmExtras[4] ?? 0) + 6;
        if ($skinType === 'oily' || $skinType === 'combination') $pmExtras[3] = 5;
        $pm = self::bestForRole('moisturizer_pm', $products, $profile, $result, $pmExtras, []);
        if ($pm !== null && ($amMoist === null || (int) $pm['id'] !== (int) $amMoist['id'])) {
            // Only add a second moisturiser when it clearly earns its place.
            $amRaw = $amMoist ? self::rawScore($amMoist['product'], $profile, $result, $amExtras[$amMoist['id']] ?? 0) : 0;
            if ($amMoist === null || $pm['raw'] > $amRaw + 2) {
                $selected[(int) $pm['id']] = ['role' => 'moisturizer_pm', 'raw' => $pm['raw']];
            }
        }

        // 7) Occasional physical scrub — only for tolerant skin without blemishes or BHA.
        $textureNeed = $has('texture') || (int) ($metrics['texture'] ?? 0) >= 58;
        if ($textureNeed && !$hasAcneCleanser && !$has('acne') && !$has('redness') && $sensitivity !== 'high' && ($sensitivity === 'low' || $skinType !== 'sensitive')) {
            if ($sensitivity === 'low' || ($sensitivity === 'moderate' && !$has('dryness'))) {
                $pick = self::bestForRole('scrub', $products, $profile, $result, [], array_keys($selected));
                if ($pick !== null) $selected[(int) $pick['id']] = ['role' => 'scrub', 'raw' => $pick['raw']];
            }
        }

        // Convert to public recommendations.
        $recs = [];
        foreach ($selected as $pid => $meta) {
            $product = $products[$pid];
            $pub = product_public($product);
            $pub['role'] = $meta['role'];
            $pub['raw_score'] = $meta['raw'];
            $pub['match_score'] = (int) clamp_num(round(55 + $meta['raw'] * 0.42), 60, 98);
            $pub['is_best'] = false;
            $pub['reasons'] = self::buildReasons($product, $meta['role'], $profile, $result, $selected, $products, ($amMoist && (int) $amMoist['id'] === $pid && !isset($selected[$pid]) ? true : false));
            $pub['cautions'] = self::buildCautions($product, $meta['role'], $profile, $result, $selected, $products);
            // Keep display reasons concise.
            $pub['reasons'] = array_slice(array_values(array_unique($pub['reasons'])), 0, 4);
            $pub['cautions'] = array_slice(array_values(array_unique($pub['cautions'])), 0, 4);
            $recs[] = $pub;
        }

        // Sort by raw fit for the "Best Match" ordering, then assign the top two badges.
        usort($recs, function ($a, $b) {
            if ($a['raw_score'] == $b['raw_score']) return $a['id'] - $b['id'];
            return ($a['raw_score'] < $b['raw_score']) ? 1 : -1;
        });
        foreach ($recs as $i => &$rec) {
            $rec['is_best'] = $i < 2;
            unset($rec['raw_score']);
        }
        unset($rec);

        return $recs;
    }

    private static function roleSelected(array $selected, array $products, string $tag): bool
    {
        foreach ($selected as $id => $meta) {
            if ($meta['role'] === $tag) return true;
        }
        return false;
    }

    private static function buildReasons(array $product, string $role, array $profile, array $result, array $selected, array $products, bool $unused = false): array
    {
        $lang = I18n::valid($profile['language'] ?? I18n::current());
        $reasons = [];
        $fit = (float) ($product['skin_fit'][$profile['skin_type']] ?? 0);
        $effective = $result['effective_concerns'] ?? [];
        $metrics = $result['photo_metrics'] ?? [];
        $key = array_map(function ($i) { return $i['name']; }, array_slice($product['ingredients'], 0, 3));
        $keyText = implode(', ', array_slice($key, 0, 2));

        // 1) Skin type / sensitivity fit.
        if ($profile['sensitivity'] === 'high' && ($product['skin_fit']['sensitive'] ?? 0) >= 20) {
            $reasons[] = I18n::t($lang, 'rec.fit_sensitive');
        } elseif ($fit >= 22) {
            $reasons[] = I18n::t($lang, 'rec.fit_strong', ['skin' => I18n::t($lang, 'skin_lower.' . $profile['skin_type'])]);
        } elseif ($fit >= 12) {
            $reasons[] = I18n::t($lang, 'rec.fit_works', [
                'skin' => I18n::t($lang, 'skin_lower.' . $profile['skin_type']),
                'sensitivity' => I18n::t($lang, 'sensitivity_lower.' . $profile['sensitivity']),
            ]);
        } else {
            $reasons[] = I18n::t($lang, 'rec.fit_specific');
        }

        // 2) Concern match with actual key ingredients from the catalogue.
        $matched = array_values(array_intersect($product['helps'], $effective));
        if ($matched) {
            $labels = array_map(function ($c) use ($lang) { return mb_strtolower(I18n::t($lang, 'concern.' . $c), 'UTF-8'); }, array_slice($matched, 0, 2));
            $reasons[] = I18n::t($lang, 'rec.targets', [
                'concerns' => implode(' ' . I18n::t($lang, 'join.and') . ' ', $labels),
                'ingredients' => $keyText,
            ]);
        }

        // 3) Photo-derived cue, when relevant.
        $redness = (int) ($metrics['redness'] ?? 0);
        $uneven = (int) ($metrics['unevenness'] ?? 0);
        $shine = (int) ($metrics['shine'] ?? 0);
        $texture = (int) ($metrics['texture'] ?? 0);
        if ($redness >= 55 && in_array('redness', $product['helps'], true)) {
            $reasons[] = I18n::t($lang, 'rec.photo_redness', ['ingredient' => $key[0]]);
        } elseif ($uneven >= 45 && (in_array('uneven_tone', $product['helps'], true) || in_array('dullness', $product['helps'], true))) {
            $reasons[] = I18n::t($lang, 'rec.photo_uneven');
        } elseif ($shine >= 52 && (in_array('oiliness', $product['helps'], true) || in_array('moisturizer_gel', $product['role_tags'], true))) {
            $reasons[] = I18n::t($lang, 'rec.photo_shine');
        } elseif ($texture >= 58 && in_array('texture', $product['helps'], true)) {
            $reasons[] = I18n::t($lang, 'rec.photo_texture');
        }

        // 4) Routine role / usage logic.
        $roleText = [
            'cleanser_base', 'cleanser_acne', 'serum_soothe', 'serum_bright', 'serum_age', 'eye',
            'moisturizer_gel', 'moisturizer_rich', 'moisturizer_lotion', 'moisturizer_am', 'moisturizer_pm', 'spf', 'scrub',
        ];
        if (in_array($role, $roleText, true)) {
            $reasons[] = I18n::t($lang, 'rec.role.' . $role);
        }
        if ($role === 'moisturizer_am') {
            $hasDifferentPm = false;
            foreach ($selected as $pid => $meta) {
                if ($meta['role'] === 'moisturizer_pm') {
                    $hasDifferentPm = true;
                }
            }
            if (!$hasDifferentPm) {
                $reasons[] = I18n::t($lang, 'rec.pm_reuse');
            }
        }
        return $reasons;
    }

    private static function buildCautions(array $product, string $role, array $profile, array $result, array $selected, array $products): array
    {
        $lang = I18n::valid($profile['language'] ?? I18n::current());
        $cautions = [];
        foreach (($product['cautions'] ?? []) as $c) {
            $cautions[] = I18n::content($c, $lang);
        }
        $isActive = self::hasTag($product, 'salicylic_acid') || self::hasTag($product, 'physical_exfoliant') || self::hasTag($product, 'vitamin_c');
        if ($profile['sensitivity'] === 'high' && $isActive) {
            $cautions[] = I18n::t($lang, 'rec.cautious_high_sens');
        }
        if (trim((string) ($profile['irritation_history'] ?? '')) !== '' && $isActive) {
            $cautions[] = I18n::t($lang, 'rec.cautious_irritation');
        }
        if ($role === 'scrub') {
            $hasLeaveOnActive = false;
            foreach ($selected as $pid => $meta) {
                if (in_array($meta['role'], ['serum_bright', 'serum_age'], true)) $hasLeaveOnActive = true;
            }
            if ($hasLeaveOnActive) {
                $cautions[] = I18n::t($lang, 'rec.cautious_scrub_diff');
            }
        }
        $conflicts = self::allergyConflicts($product, $profile);
        if ($conflicts) {
            $cautions[] = I18n::t($lang, 'rec.cautious_allergy', ['conflicts' => implode(', ', $conflicts)]);
        } elseif (trim((string) ($profile['allergies'] ?? '')) !== '') {
            $cautions[] = I18n::t($lang, 'rec.cautious_check_pack');
        }
        return $cautions;
    }
}
