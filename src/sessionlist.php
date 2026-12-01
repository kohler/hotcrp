<?php
// sessionlist.php -- HotCRP helper class for lists carried across pageloads
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

class SessionList {
    /** @var string
     * @readonly */
    public $listid;
    /** @var list<int>
     * @readonly */
    public $ids;
    /** @var ?string
     * @readonly */
    public $description;
    /** @var ?string
     * @readonly */
    public $urlbase;
    /** @var ?bool
     * @readonly */
    public $highlight;
    /** @var ?string
     * @readonly */
    public $digest;

    /** Most IDs (or, with ranges, entries) `decode_ids` returns. */
    const DECODE_LIMIT = 100000;

    /** @param string $listid
     * @param list<int> $ids
     * @param ?string $description */
    function __construct($listid, $ids, $description = null) {
        $this->listid = $listid;
        $this->ids = $ids;
        $this->description = $description;
    }

    /** @param string $urlbase
     * @return $this
     * @suppress PhanAccessReadOnlyProperty */
    function set_urlbase($urlbase) {
        $this->urlbase = $urlbase;
        return $this;
    }

    /** @param bool $highlight
     * @return $this
     * @suppress PhanAccessReadOnlyProperty */
    function set_highlight($highlight) {
        $this->highlight = !!$highlight;
        return $this;
    }

    /** @return string */
    function list_type() {
        $pos = strpos($this->listid, "/");
        return $pos > 0 ? substr($this->listid, 0, $pos) : $this->listid;
    }

    /** @param string $s
     * @return ?list<int|array{int,int}> */
    static function decode_ids($s, $allow_ranges = false) {
        if (str_starts_with($s, "[")
            && strpos($s, "{") === false
            && ($a = json_decode($s)) !== null) {
            return is_int_list($a) && count($a) <= self::DECODE_LIMIT ? $a : null;
        }

        $a = [];
        $l = strlen($s);
        $i = 0;
        $next = 0;
        $sign = 1;
        $include_after = false;
        while (true) {
            if (!is_int($next) || count($a) > self::DECODE_LIMIT) {
                return null;
            } else if ($i === $l) {
                return $a;
            }

            $ch = ord($s[$i]);
            if ($ch >= 48 && $ch <= 57) {
                $n1 = 0;
                while ($ch >= 48 && $ch <= 57) {
                    $n1 = 10 * $n1 + $ch - 48;
                    ++$i;
                    $ch = $i !== $l ? ord($s[$i]) : 0;
                }
                $n2 = $n1;
                if ($ch === 45 && $i + 1 < $l && ctype_digit($s[$i + 1])) {
                    ++$i;
                    $ch = ord($s[$i]);
                    $n2 = 0;
                    while ($ch >= 48 && $ch <= 57) {
                        $n2 = 10 * $n2 + $ch - 48;
                        ++$i;
                        $ch = $i !== $l ? ord($s[$i]) : 0;
                    }
                }
                if (!is_int($n1) || !is_int($n2)) {
                    return null;
                }
                if ($n2 - $n1 > 10 && $allow_ranges) {
                    $a[] = [$n1, $n2];
                    $n1 = $n2 + 1;
                } else if ($n2 - $n1 >= self::DECODE_LIMIT - count($a)) {
                    return null;
                } else {
                    while ($n1 <= $n2) {
                        $a[] = $n1;
                        ++$n1;
                    }
                }
                $next = $n1;
                $sign = 1;
                continue;
            }

            ++$i;
            $add0 = $skip = 0;
            if ($ch >= 97 && $ch <= 104) { // a-h
                $add0 = $ch - 96;
            } else if ($ch >= 105 && $ch <= 112) { // i-p
                $skip = $ch - 104;
            } else if ($ch >= 117 && $ch <= 120) { // u-x
                $next += ($ch - 116) * 8 * $sign;
                continue;
            } else if ($ch === 113 || $ch === 114 || $ch === 116) { // qrt
                $j = 0;
                while ($i !== $l && ctype_digit($s[$i])) {
                    $j = 10 * $j + ord($s[$i]) - 48;
                    ++$i;
                }
                if ($ch === 113) { // q
                    $add0 = $j;
                } else if ($ch === 114) { // r
                    $skip = $j;
                } else {
                    $skip = -$j;
                }
            } else if ($ch >= 65 && $ch <= 72) { // A-H
                $add0 = $ch - 64;
                $skip = 1;
            } else if ($ch >= 73 && $ch <= 80) { // I-P
                $add0 = $ch - 72;
                $skip = 2;
            } else if ($ch === 122) { // z
                $sign = -$sign;
            } else if ($ch === 90) { // Z
                $sign = -$sign;
                $skip = 2;
            } else if ($ch === 81 && $i === 1) { // Q
                $include_after = true;
                continue;
            } else if (($ch >= 9 && $ch <= 13) || $ch === 32
                       || $ch === 35 || $ch === 39 || $ch === 44
                       || $ch === 91 || $ch === 93 || $ch === 115) {
                // \s # ' , [ ] s : ignore
            } else {
                return null;
            }

            if ($add0 > 10 && $allow_ranges) {
                $a[] = [$next, $next + $sign * $add0 - $sign];
                $next += $add0 * $sign;
            } else if (!is_int($add0) || $add0 > self::DECODE_LIMIT - count($a)) {
                return null;
            } else {
                while ($add0 !== 0) {
                    $a[] = $next;
                    $next += $sign;
                    --$add0;
                }
            }
            $next += $skip * $sign;
            if ($skip !== 0 && $include_after) {
                $a[] = $next;
                $next += $sign;
            }
        }
    }

    /** @param list<string> $a
     * @return bool */
    static private function encoding_ends_numerically($a) {
        $w = $a[count($a) - 1];
        return is_int($w) || ctype_digit($w[strlen($w) - 1]);
    }

    /** @param list<string> $a
     * @return bool */
    static private function encoding_ends_with_r($a) {
        $w = $a[count($a) - 1];
        return !is_int($w) && $w[0] === "r";
    }

    /** @param list<int> $ids
     * @return string */
    static function encode_ids($ids) {
        return self::encode_ranges($ids);
    }

    /** Encode a list of IDs given as ints and/or inclusive `[first, last]`
     * ranges. A range with `first > last` runs downward. The result is the
     * same as `encode_ids` on the expanded list.
     * @param list<int|array{int,int}> $rs
     * @return string */
    static function encode_ranges($rs) {
        if (empty($rs)) {
            return "";
        }
        // Q at start: i-p, r, t, Z, A-P are followed by implicit `a` (1 present paper)
        // a-h: range of 1-8 sequential present papers
        // i-p: range of 1-8 sequential missing papers
        // u, v, w, x: 8, 16, 24, 32 sequential missing papers
        // q<N>: range of <N> sequential present papers
        // r<N>: range of <N> sequential missing papers
        // t<N>: range of -<N> sequential missing papers
        // <N>[-<N>]: include <N>, set direction forwards
        // z: switch direction
        // Z: like z + j
        // A-H: like a-h + i
        // I-P: like a-h + j
        // [#s\[\],']: ignored
        $lo = $hi = [];
        foreach ($rs as $r) {
            if (is_int($r)) {
                $lo[] = $hi[] = $r;
            } else {
                $lo[] = $r[0];
                $hi[] = $r[1];
            }
        }
        $nr = count($lo);
        $a = ["Q", (string) $lo[0]];
        '@phan-var list<string> $a';
        $sign = 1;
        $next = $lo[0] + 1;
        // cursor: ID `$x` within run `$r`
        $r = 0;
        $x = $lo[0];
        while (true) {
            // advance cursor
            if ($x !== $hi[$r]) {
                $x += $hi[$r] > $lo[$r] ? 1 : -1;
            } else if (++$r !== $nr) {
                $x = $lo[$r];
            } else {
                break;
            }

            // maybe switch direction
            if ($x !== $hi[$r]) {
                $nx = $x + ($hi[$r] > $lo[$r] ? 1 : -1);
            } else if ($r + 1 !== $nr) {
                $nx = $lo[$r + 1];
            } else {
                $nx = null;
            }
            if ($x < $next
                && ($sign === -1 || ($nx !== null && $nx < $x))) {
                $want_sign = -1;
            } else {
                $want_sign = 1;
            }
            if (($sign > 0) !== ($want_sign > 0)) {
                $sign = -$sign;
                $a[] = "z";
            }

            // extend run of sequential IDs in direction `$sign`
            $skip = ($x - $next) * $sign;
            $include = 1;
            while (true) {
                if ($x !== $hi[$r] && ($hi[$r] <=> $lo[$r]) === $sign) {
                    $include += abs($hi[$r] - $x);
                    $x = $hi[$r];
                }
                if ($x === $hi[$r]
                    && $r + 1 !== $nr
                    && $lo[$r + 1] === $x + $sign) {
                    ++$r;
                    $x = $lo[$r];
                    ++$include;
                } else {
                    break;
                }
            }

            $last = $a[count($a) - 1];
            if ($skip < 0) {
                if ($sign === 1 && $skip <= -100) {
                    $a[] = "s" . ($next + $skip);
                } else {
                    $a[] = "t" . -$skip;
                }
                --$include;
            } else if ($skip === 2 && $last === "z") {
                $a[count($a) - 1] = "Z";
                --$include;
            } else if ($skip === 1 && $last >= "a" && $last <= "h") {
                $a[count($a) - 1] = chr(ord($last) - 32);
                --$include;
            } else if ($skip === 2 && $last >= "a" && $last <= "h") {
                $a[count($a) - 1] = chr(ord($last) - 32 + 8);
                --$include;
            } else if ($skip >= 1 && $skip <= 8) {
                $a[] = chr(104 + $skip);
                --$include;
            } else if ($skip >= 9 && $skip <= 40) {
                $a[] = chr(116 + (($skip - 1) >> 3)) . chr(105 + (($skip - 1) & 7));
                --$include;
            } else if ($skip >= 41) {
                $a[] = "r" . $skip;
                --$include;
            }
            if ($include !== 0) {
                if ($include <= 8) {
                    $a[] = chr(96 + $include);
                } else if ($include <= 16) {
                    $a[] = "h" . chr(88 + $include);
                } else {
                    $a[] = "q" . $include;
                }
            }

            $next = $x + $sign;
        }
        return join("", $a);
    }

    /** @param string $urlbase
     * @return bool */
    static function urlbase_is_site_relative($urlbase) {
        // `urlbase` round-trips through the browser; accept only a
        // site-relative page reference like those `hoturl` generates:
        // no scheme, no leading slash, no backslash, no dot segments
        return !!preg_match('/\A[a-z][-a-z0-9_.]*+(?:\/(?!(?:\.|%2e){2}|[\/\\\\])[^\/\\\\?#]*+)*+(?:\z|[?#])/i', $urlbase);
    }

    /** @param Contact $user
     * @param string $info
     * @param string $type
     * @return ?SessionList */
    static function decode_info_string($user, $info, $type) {
        if (($j = Json::decode_user($info, 1 << 20))
            && is_object($j)
            && (!isset($j->listid) || is_string($j->listid))) {
            return self::decode_hotlist($user, $j, $type);
        }

        if ($type === "p"
            && str_starts_with($info, "p/")
            && ($args = PaperSearch::unparse_listid($info))) {
            $search = new PaperSearch($user, $args);
            return $search->session_list_object();
        }

        return null;
    }

    /** @param Contact $user
     * @param object $j
     * @param string $type
     * @return ?SessionList
     * @suppress PhanAccessReadOnlyProperty */
    static private function decode_hotlist($user, $j, $type) {
        $listid = $j->listid ?? $type;
        if ($listid !== $type && !str_starts_with($listid, "{$type}/")) {
            return null;
        }

        $ids = $j->ids ?? null;
        if (is_string($ids)) {
            if (($ids = self::decode_ids($ids)) === null)
                return null;
        } else if ($ids !== null && !is_int_list($ids)) {
            return null;
        }
        '@phan-var-force ?list<int> $ids';

        $digest = is_string($j->digest ?? null) ? $j->digest : null;
        '@phan-var-force ?string $digest';

        if ($ids === null && $digest === null) {
            return null;
        }

        $list = new SessionList($listid, $ids);
        if (isset($j->description) && is_string($j->description)) {
            /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
            $list->description = $j->description;
        }
        if (isset($j->urlbase)
            && is_string($j->urlbase)
            && self::urlbase_is_site_relative($j->urlbase)) {
            $list->urlbase = $j->urlbase;
        }
        if ($j->highlight ?? false) {
            $list->highlight = true;
        }
        $list->digest = $digest;
        return $list;
    }

    /** Return this list's site-relative URL. If `$user` is given, include
     * their default URL parameters.
     * @param ?Contact $user
     * @return ?string */
    function full_site_relative_url($user) {
        if ($this->urlbase === null) {
            return null;
        }
        $args = [];
        foreach ($user ? $user->hoturl_defaults() : [] as $k => $v) {
            $args[$k] = urlencode($v);
        }
        $url = $this->urlbase;
        if (preg_match('/\Ap\/[^\/]*\/([^\/]*)(?:|\/([^\/]*))\z/', $this->listid, $m)) {
            if ($m[1] !== "" || str_starts_with($url, "search")) {
                $url .= (strpos($url, "?") ? "&" : "?") . "q=" . $m[1];
            }
            if (isset($m[2]) && $m[2] !== "") {
                foreach (explode("&", $m[2]) as $kv) {
                    $eq = strpos($kv, "=");
                    $args[substr($kv, 0, $eq)] = substr($kv, $eq + 1);
                }
            }
        }
        foreach ($args as $k => $v) {
            if (!preg_match('/[&?]' . preg_quote($k) . '=/', $url)) {
                $sep = strpos($url, "?") === false ? "?" : "&";
                $url = "{$url}{$sep}{$k}={$v}";
            }
        }
        return $url;
    }

    /** @return string */
    function info_string() {
        $j = [];
        if ($this->listid !== null) {
            $j["listid"] = $this->listid;
        }
        if ($this->description !== null) {
            $j["description"] = $this->description;
        }
        if ($this->urlbase !== null) {
            $j["urlbase"] = $this->urlbase;
        }
        if ($this->highlight) {
            $j["highlight"] = $this->highlight;
        }
        if ($this->digest !== null) {
            $j["digest"] = $this->digest;
        }
        // The JS digest mechanism must remove all potentially-long components
        // of the sessionlist object, currently `ids` and `sorted_ids`.
        if ($this->ids !== null) {
            $j["ids"] = self::encode_ids($this->ids);
        }
        return json_encode_db($j);
    }

    /** @param 'p'|'u' $type
     * @return ?SessionList */
    static function load_cookie(Contact $user, $type) {
        $found = null;
        foreach ($_COOKIE as $k => $v) {
            if (str_starts_with($k, "hotlist-info-")
                && ($found === null || strnatcmp($k, $found) > 0))
                $found = $k;
        }
        if ($found
            && ($list = SessionList::decode_info_string($user, $_COOKIE[$found], $type))
            && $list->list_type() === $type) {
            return $list;
        }
        return null;
    }

    function set_cookie(Qrequest $qreq) {
        $t = round(microtime(true) * 1000);
        $qreq->set_cookie("hotlist-info-" . $t, $this->info_string(), Conf::$now + 20);
    }

    /** Return true if this list might contain `$id`. A digested list, whose
     * IDs are only known to the browser, might contain anything.
     * @param int $id
     * @return bool */
    function possibly_active($id) {
        return ($this->ids !== null && in_array($id, $this->ids))
            || !!$this->digest;
    }
}
