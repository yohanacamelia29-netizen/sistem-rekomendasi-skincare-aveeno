<?php
class RoutineEngine
{
    private static function summary(array $rec, string $title, string $note, string $roleLabel = ''): array
    {
        $ings = [];
        foreach (array_slice($rec['ingredients'] ?? [], 0, 3) as $i) {
            $ings[] = $i['name'];
        }
        return [
            'title' => $title,
            'role_label' => $roleLabel ?: $title,
            'product_id' => (int) $rec['id'],
            'name' => $rec['name'],
            'short_name' => $rec['short_name'],
            'image' => $rec['image'],
            'image_style' => $rec['image_style'] ?? '',
            'key_ingredients' => $ings,
            'reason' => $rec['card_desc'],
            'note' => $note,
            'schedule' => $rec['schedule'] ?? [],
            'frequency' => $rec['frequency'] ?? '',
        ];
    }

    private static function placeholder(string $title, string $name, string $note, string $roleLabel = '', string $reason = ''): array
    {
        return [
            'title' => $title,
            'role_label' => $roleLabel ?: $title,
            'product_id' => null,
            'name' => $name,
            'short_name' => $name,
            'image' => '',
            'image_style' => '',
            'key_ingredients' => [],
            'reason' => $reason !== '' ? $reason : 'Not matched automatically because of your allergy/profile notes.',
            'note' => $note,
            'schedule' => [],
            'frequency' => '',
        ];
    }

    private static function firstByRole(array $recs, array $roles): ?array
    {
        foreach ($roles as $role) {
            foreach ($recs as $rec) {
                if (($rec['role'] ?? '') === $role) {
                    return $rec;
                }
            }
        }
        return null;
    }

    public static function generate(array $recs, array $profile, array $result): array
    {
        $lang = I18n::valid($profile['language'] ?? I18n::current());
        I18n::setCurrent($lang);
        $T = function (string $key, array $vars = []) use ($lang) { return I18n::t($lang, $key, $vars); };
        $cleanse = $T('routine.cleanse');
        $treat = $T('routine.treat');
        $eyeCare = $T('routine.eye_care');
        $moisturize = $T('routine.moisturize');
        $protect = $T('routine.protect');
        $exfoliate = $T('routine.exfoliate');

        $baseCleanser = self::firstByRole($recs, ['cleanser_base']);
        $acneCleanser = self::firstByRole($recs, ['cleanser_acne']);
        $serumSoothe = self::firstByRole($recs, ['serum_soothe']);
        $serumBright = self::firstByRole($recs, ['serum_bright']);
        $serumAge = self::firstByRole($recs, ['serum_age']);
        $eye = self::firstByRole($recs, ['eye']);
        $amMoist = self::firstByRole($recs, ['moisturizer_am', 'moisturizer_gel', 'moisturizer_rich', 'moisturizer_lotion']);
        $pmMoist = self::firstByRole($recs, ['moisturizer_pm']);
        if ($pmMoist === null) $pmMoist = $amMoist;
        $spf = self::firstByRole($recs, ['spf']);
        $scrub = self::firstByRole($recs, ['scrub']);

        // Morning serum: brightening in the morning when suitable, otherwise the gentlest option.
        $amSerum = null;
        $pmSerum = null;
        if (($profile['sensitivity'] ?? 'moderate') === 'high' && $serumSoothe) {
            $amSerum = $serumSoothe;
            $pmSerum = ($serumAge && (int) $serumAge['id'] !== (int) $amSerum['id']) ? $serumAge : $serumSoothe;
        } else {
            $amSerum = $serumBright ?: ($serumAge ?: $serumSoothe);
            if ($serumAge && $amSerum && (int) $serumAge['id'] !== (int) $amSerum['id']) {
                $pmSerum = $serumAge;
            } elseif ($serumSoothe && $amSerum && (int) $serumSoothe['id'] !== (int) $amSerum['id']) {
                $pmSerum = $serumSoothe;
            } else {
                $pmSerum = $amSerum;
            }
        }

        $morning = [];
        if ($baseCleanser) {
            $morning[] = self::summary($baseCleanser, $cleanse, $T('routine.note.cleanse_base'));
        } else {
            $morning[] = self::placeholder($cleanse, $T('routine.no_cleanser_name'), $T('routine.no_cleanser_note'), $cleanse, $T('routine.placeholder_reason'));
        }
        if ($amSerum) {
            $morning[] = self::summary($amSerum, $treat, $T('routine.note.treat'));
        }
        if ($eye) {
            $morning[] = self::summary($eye, $eyeCare, $T('routine.note.eye_morning'));
        }
        if ($amMoist) {
            $morning[] = self::summary($amMoist, $moisturize, $T('routine.note.moist_am'));
        } else {
            $morning[] = self::placeholder($moisturize, $T('routine.no_moist_name'), $T('routine.no_moist_note'), $moisturize, $T('routine.placeholder_reason'));
        }
        if ($spf) {
            $morning[] = self::summary($spf, $protect, $T('routine.note.protect'));
        } else {
            $morning[] = self::placeholder($protect, $T('routine.no_spf_name'), $T('routine.no_spf_note'), $protect, $T('routine.placeholder_reason'));
        }
        foreach ($morning as $i => &$step) {
            $step['step'] = $i + 1;
        }
        unset($step);

        $night = [];
        $nightCleanser = $acneCleanser ?: $baseCleanser;
        if ($nightCleanser) {
            $note = $acneCleanser ? $T('routine.note.cleanse_acne') : $T('routine.note.cleanse_night_base');
            $night[] = self::summary($nightCleanser, $cleanse, $note);
        } else {
            $night[] = self::placeholder($cleanse, $T('routine.no_cleanser_name'), $T('routine.no_cleanser_note'), $cleanse, $T('routine.placeholder_reason'));
        }
        if ($pmSerum) {
            $night[] = self::summary($pmSerum, $treat, $T('routine.note.treat_night'));
        }
        if ($eye) {
            $night[] = self::summary($eye, $eyeCare, $T('routine.note.eye_night'));
        }
        if ($pmMoist) {
            $night[] = self::summary($pmMoist, $moisturize, $T('routine.note.moist_pm'));
        } else {
            $night[] = self::placeholder($moisturize, $T('routine.no_moist_name'), $T('routine.no_moist_note'), $moisturize, $T('routine.placeholder_reason'));
        }
        if ($scrub) {
            $night[] = self::summary($scrub, $exfoliate, $T('routine.note.scrub'));
        }
        foreach ($night as $i => &$step) {
            $step['step'] = $i + 1;
        }
        unset($step);

        if ($spf) {
            $midday = [
                'title' => $T('routine.midday.title'),
                'window' => $T('routine.midday.window'),
                'product_id' => (int) $spf['id'],
                'name' => $spf['name'],
                'short_name' => $spf['short_name'],
                'image' => $spf['image'],
                'image_style' => $spf['image_style'] ?? '',
                'note' => $T('routine.midday.note', ['spf' => $spf['short_name']]),
            ];
        } else {
            $midday = [
                'title' => $T('routine.midday.title'),
                'window' => $T('routine.midday.window'),
                'product_id' => null,
                'name' => $T('routine.midday.physical_name'),
                'short_name' => $T('routine.midday.physical_name'),
                'image' => '',
                'image_style' => '',
                'note' => $T('routine.midday.physical_note'),
            ];
        }

        $proTips = [
            'morning' => $T('routine.tip.morning'),
            'night' => $T('routine.tip.night'),
        ];
        $hydration = $result['hydration']['status'] ?? 'balanced';
        if ($hydration !== 'balanced' && ($profile['skin_type'] ?? '') === 'dry') {
            $proTips['night'] = $T('routine.tip.night_dry');
        }

        return [
            'morning' => $morning,
            'midday' => $midday,
            'night' => $night,
            'pro_tips' => $proTips,
            'generated_at' => now_iso(),
        ];
    }
}
