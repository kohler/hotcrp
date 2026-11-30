<?php
// settings/s_tagemoji.php -- HotCRP settings > tags > emoji
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class TagEmoji_Setting {
    /** @var string */
    public $id = "\$";
    /** @var string */
    public $emoji = "";
    /** @var string */
    public $tags = "";
    /** @var bool */
    public $deleted = false;

    /** @param string $emoji
     * @return TagEmoji_Setting */
    static function make($emoji) {
        $tes = new TagEmoji_Setting;
        $tes->id = $tes->emoji = $emoji;
        return $tes;
    }

    /** @param string $tag */
    function add($tag) {
        if ($tag !== "") {
            $this->tags = $this->tags === "" ? $tag : "{$this->tags} {$tag}";
        }
    }
}

class TagEmoji_SettingParser extends SettingParser {
    /** @param string $s
     * @return ?string */
    static function parse_emoji($s, Conf $conf) {
        $s = trim($s);
        if (strlen($s) > 2 && str_starts_with($s, ":") && str_ends_with($s, ":")) {
            return $conf->emoji_code_map()[strtolower(substr($s, 1, -1))] ?? null;
        }
        // Non-ASCII characters other than spaces and controls, plus ASCII
        // keycap bases like `#️⃣`
        if ($s !== ""
            && strlen($s) <= 64
            && preg_match('/\A(?:[#*0-9](?=\x{FE0F}?\x{20E3})|[^\x00-\x7F\p{Z}\p{Cc}])+\z/u', $s)) {
            return $s;
        }
        return null;
    }

    function set_oldv(Si $si, SettingValues $sv) {
        if ($si->name0 === "tag_emoji/" && $si->name2 === "") {
            $sv->set_oldv($si, new TagEmoji_Setting);
        }
    }

    function prepare_oblist(Si $si, SettingValues $sv) {
        // match requests by emoji, not emoji code
        if ($sv->use_req()) {
            for ($ctr = 1;
                 $sv->has_req("{$si->name}/{$ctr}/id") || $sv->has_req("{$si->name}/{$ctr}/emoji");
                 ++$ctr) {
                foreach (["id", "emoji"] as $k) {
                    $n = "{$si->name}/{$ctr}/{$k}";
                    if (($v = $sv->reqstr($n)) !== null
                        && ($e = self::parse_emoji($v, $sv->conf)) !== null
                        && $e !== $v) {
                        $sv->set_req($n, $e);
                    }
                }
            }
        }

        $emap = [];
        foreach (explode(" ", $sv->oldv($si) ?? "") as $k) {
            if (($p = strpos($k, "=")) > 0) {
                $e = substr($k, $p + 1);
                $emap[$e] = $emap[$e] ?? TagEmoji_Setting::make($e);
                $emap[$e]->add(substr($k, 0, $p));
            }
        }
        $sv->append_oblist($si->name, array_values($emap), "emoji");
    }

    private function _apply_tag_emoji_req(Si $si, SettingValues $sv) {
        $bs = [];
        foreach ($sv->oblist_nondeleted_keys($si->name) as $ctr) {
            $er = $sv->object_newv("{$si->name}/{$ctr}");
            if ($er->emoji === "") {
                if (!$sv->has_error_at("{$si->name}/{$ctr}/emoji")) {
                    $sv->error_at("{$si->name}/{$ctr}/emoji", "<0>Entry required");
                }
                continue;
            }
            foreach (explode(" ", $er->tags) as $tag) {
                if ($tag !== "")
                    $bs[] = "{$tag}={$er->emoji}";
            }
        }
        if ($sv->update($si, join(" ", array_unique($bs)))) {
            $sv->mark_invalidate_caches("tags");
        }
    }

    function apply_req(Si $si, SettingValues $sv) {
        if ($si->name === "tag_emoji") {
            $this->_apply_tag_emoji_req($si, $sv);
            return true;
        }
        if ($si->name0 === "tag_emoji/" && $si->name2 === "/emoji") {
            $v = $sv->base_parse_req($si->name) ?? "";
            if (($e = self::parse_emoji($v, $sv->conf)) !== null) {
                $sv->save($si, $e);
            } else {
                $sv->error_at($si, "<0>Unknown emoji ‘{$v}’");
            }
            return true;
        }
        return false;
    }
}
