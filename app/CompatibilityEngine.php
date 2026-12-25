<?php
class CompatibilityEngine
{
    private static function tag(array $p, string $tag): bool
    {
        return in_array($tag, $p['active_tags'] ?? [], true);
    }

    private static function hasRoleTag(array $p, array $tags): bool
    {
        return count(array_intersect($p['role_tags'] ?? [], $tags)) > 0;
    }

    /**
     * Rule-based compatibility check for two or more products.
     * Every result is traceable to ingredients/roles in the catalogue and the user's profile.
     */
    public static function check(array $products, array $profile): array
    {
        $products = array_values($products);
        $lang = I18n::valid($profile['language'] ?? I18n::current());
        $T = function (string $key, array $vars = []) use ($lang) { return I18n::t($lang, $key, $vars); };
        $level = 0; // 0 compatible, 1 caution, 2 not recommended
        $strong = 0;
        $cautions = [];
        $positives = [];
        $skinType = $profile['skin_type'] ?? 'combination';
        $sensitivity = $profile['sensitivity'] ?? 'moderate';
        $skinLabel = $T('skin_lower.' . $skinType);

        // Duplicate product guard.
        $ids = array_map(function ($p) { return (int) $p['id']; }, $products);
        if (count($ids) !== count(array_unique($ids))) {
            return [
                'status' => 'not_recommended',
                'title' => $T('compat.duplicate.title'),
                'message' => $T('compat.duplicate.message'),
                'reasons' => [$T('compat.duplicate.reason')],
                'cautions' => [$T('compat.duplicate.caution')],
                'score' => 0,
                'product_ids' => array_values(array_unique($ids)),
            ];
        }

        // Profile allergy check first — this can veto a pair regardless of formula synergy.
        foreach ($products as $p) {
            $conflicts = RecommendationEngine::allergyConflicts($p, $profile);
            if ($conflicts) {
                $level = 2;
                $strong++;
                $cautions[] = $T('compat.allergy', ['product' => $p['short_name'], 'conflicts' => implode(', ', $conflicts)]);
            }
        }

        // Pairwise ingredient rules.
        $count = count($products);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $products[$i];
                $b = $products[$j];
                $aName = $a['short_name'];
                $bName = $b['short_name'];
                $aScrub = self::tag($a, 'physical_exfoliant');
                $bScrub = self::tag($b, 'physical_exfoliant');
                $aBha = self::tag($a, 'salicylic_acid');
                $bBha = self::tag($b, 'salicylic_acid');
                $aVitC = self::tag($a, 'vitamin_c');
                $bVitC = self::tag($b, 'vitamin_c');
                $aUv = self::tag($a, 'uv_filters');
                $bUv = self::tag($b, 'uv_filters');
                $aSerum = self::hasRoleTag($a, ['serum_soothe', 'serum_bright', 'serum_age']);
                $bSerum = self::hasRoleTag($b, ['serum_soothe', 'serum_bright', 'serum_age']);
                $aActiveSerum = self::hasRoleTag($a, ['serum_bright', 'serum_age']);
                $bActiveSerum = self::hasRoleTag($b, ['serum_bright', 'serum_age']);
                $aEye = in_array('eye', $a['role_tags'] ?? [], true);
                $bEye = in_array('eye', $b['role_tags'] ?? [], true);
                $aCleanser = ($a['filter_group'] ?? '') === 'cleanser';
                $bCleanser = ($b['filter_group'] ?? '') === 'cleanser';
                $aNia = self::tag($a, 'niacinamide') && !$aCleanser;
                $bNia = self::tag($b, 'niacinamide') && !$bCleanser;

                // 1. Physical scrub + BHA cleanser
                if (($aScrub && $bBha) || ($bScrub && $aBha)) {
                    $level = 2;
                    $strong++;
                    $cautions[] = $T('compat.c.scrub_bha');
                }

                // 2. Physical scrub + vitamin C or age-renewal serum
                if (($aScrub && ($bVitC || $bActiveSerum)) || ($bScrub && ($aVitC || $aActiveSerum))) {
                    $serumName = $aScrub ? $bName : $aName;
                    if ($sensitivity === 'high') {
                        $level = 2;
                        $strong++;
                        $cautions[] = $T('compat.c.scrub_serum_high', ['serum' => $serumName]);
                    } else {
                        $level = max($level, 1);
                        $cautions[] = $T('compat.c.scrub_serum_normal', ['serum' => $serumName]);
                    }
                }

                // 3. Salicylic acid cleanser + vitamin C serum
                if (($aBha && $bVitC) || ($bBha && $aVitC)) {
                    if ($sensitivity === 'high') {
                        $level = 2;
                        $strong++;
                        $cautions[] = $T('compat.c.bha_vitc_high');
                    } else {
                        $level = max($level, 1);
                        $cautions[] = $T('compat.c.bha_vitc_normal');
                    }
                }

                // 4. Two leave-on serums
                if ($aSerum && $bSerum) {
                    if ($sensitivity === 'high') {
                        $level = 2;
                        $strong++;
                        $cautions[] = $T('compat.c.two_serums_high');
                    } else {
                        $level = max($level, 1);
                        $cautions[] = $T('compat.c.two_serums_normal');
                    }
                }

                // 5. Two cleansers
                if ($aCleanser && $bCleanser) {
                    $level = max($level, 1);
                    $cautions[] = $T('compat.c.two_cleansers');
                }

                // 6. Two sunscreens
                if ($aUv && $bUv) {
                    $level = max($level, 1);
                    $cautions[] = $T('compat.c.two_sunscreens');
                }

                // 7. Eye gel + exfoliating products
                if (($aEye && ($bScrub || $bBha)) || ($bEye && ($aScrub || $aBha))) {
                    $level = max($level, 1);
                    $cautions[] = $T('compat.c.eye_exfoliant');
                }

                // 8. BHA + niacinamide leave-on is generally a supportive pairing; flag only for high sensitivity.
                if ((($aBha && $bNia) || ($bBha && $aNia)) && $sensitivity === 'high') {
                    $level = max($level, 1);
                    $cautions[] = $T('compat.c.bha_nia_high');
                }
            }
        }

        // Gentle, profile-aware positives.
        $allSensitiveFriendly = true;
        $allFitUserSkin = true;
        foreach ($products as $p) {
            if ((int) ($p['skin_fit']['sensitive'] ?? 0) < 12) $allSensitiveFriendly = false;
            if ((int) ($p['skin_fit'][$skinType] ?? 0) < 8) $allFitUserSkin = false;
        }
        $scope = $count > 2 ? $T('compat.scope_all') : $T('compat.scope_both');
        if ($sensitivity === 'high' && $allSensitiveFriendly) {
            $positives[] = $T($count > 2 ? 'compat.pos_high_all' : 'compat.pos_high_both');
        }
        if ($allFitUserSkin) {
            $positives[] = $T('compat.pos_fit', ['scope' => $scope, 'skin' => $skinLabel]);
        }

        $anyUv = false;
        $hasHarsh = false;
        foreach ($products as $p) {
            if (self::tag($p, 'uv_filters')) $anyUv = true;
            if (self::tag($p, 'salicylic_acid') || self::tag($p, 'physical_exfoliant') || self::tag($p, 'vitamin_c')) $hasHarsh = true;
        }
        if ($anyUv) {
            $positives[] = $T('compat.pos_sunscreen');
        }
        if (!$hasHarsh) {
            $positives[] = $T('compat.pos_no_harsh');
        }
        $categories = array_values(array_unique(array_map(function ($p) use ($lang) {
            return I18n::content($p['category'], $lang);
        }, $products)));
        if (count($categories) >= 2) {
            $positives[] = $T('compat.pos_steps', ['categories' => implode(' + ', array_slice($categories, 0, 3))]);
        }

        // Hydration support if at least two products contain a humectant/soothing ingredient and no harsh conflict is present.
        $hydrators = 0;
        foreach ($products as $p) {
            foreach ($p['ingredients'] as $ing) {
                $n = strtolower($ing['name']);
                if (strpos($n, 'glycerin') !== false || strpos($n, 'oat') !== false || strpos($n, 'hyaluron') !== false || strpos($n, 'panthenol') !== false) {
                    $hydrators++;
                    break;
                }
            }
        }
        if ($hydrators >= 2 && !$hasHarsh) {
            $positives[] = $T('compat.pos_hydration');
        }

        // Ensure a meaningful, readable "Why?" list in every state.
        $positives = array_values(array_unique($positives));
        $cautions = array_values(array_unique($cautions));
        $list = [];
        if ($level === 2) {
            $list = array_merge(array_slice($cautions, 0, 4), array_slice($positives, 0, 1));
            if (count($list) < 3) {
                $list[] = $T('compat.fallback_swap');
            }
        } else {
            $list = array_merge(array_slice($positives, 0, 4), array_slice($cautions, 0, 3));
            if (count($list) < 3) {
                $list[] = $T('compat.fallback_patch');
            }
        }

        if ($level === 2) {
            $status = 'not_recommended';
            $title = $T('compat.title.not_recommended');
            $message = $T('compat.msg.not_recommended');
            $score = (int) clamp_num(42 - $strong * 8 - count($cautions) * 3, 10, 49);
        } elseif ($level === 1) {
            $status = 'caution';
            $title = $T('compat.title.caution');
            $message = $T('compat.msg.caution');
            $score = (int) clamp_num(82 - count($cautions) * 8, 55, 84);
        } else {
            $status = 'compatible';
            $title = $T('compat.title.compatible');
            $message = $T('compat.msg.compatible');
            $score = (int) clamp_num(94 - count($cautions) * 4, 86, 97);
        }

        return [
            'status' => $status,
            'title' => $title,
            'message' => $message,
            'reasons' => $list,
            'cautions' => $cautions,
            'score' => $score,
            'product_ids' => $ids,
        ];
    }
}
