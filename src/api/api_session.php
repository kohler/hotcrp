<?php
// api_session.php -- HotCRP session API calls
// Copyright (c) 2008-2025 Eddie Kohler; see LICENSE.

class Session_API {
    static private function session_result(Contact $user, Qrequest $qreq, $ok) {
        $si = ["postvalue" => $qreq->post_value()];
        if ($user->email) {
            $si["email"] = $user->email;
        }
        if ($user->contactId) {
            $si["uid"] = $user->contactId;
        }
        return [
            "ok" => $ok,
            "sessioninfo" => $si
        ];
    }

    static function getsession(Contact $user, Qrequest $qreq) {
        // create session cookie
        $qreq->open_session();

        // SECURITY NOTE: This API’s purpose is to allow browser JS to
        // update its CSRF token. It also may be called by unauthenticated
        // users (`auth: false`), which enables CORS. We do not want to
        // expose user information or the CSRF token to other origins!
        if (!$qreq->same_origin()) {
            return ["ok" => true];
        }

        return self::session_result($user, $qreq, true);
    }

    /** @param Qrequest $qreq
     * @param string $v
     * @return true */
    static function change_session($qreq, $v) {
        // Best effort: apply every preference component we understand and
        // silently ignore the rest. These preferences are cosmetic and
        // independent, so partial application is correct, and lenient parsing
        // keeps clients and servers of different versions interoperable.
        $qreq->open_session();
        if (strlen($v) > 16384) {
            return true;
        }
        $view = $uldisplay = [];
        preg_match_all('/(?:\A|\s)((?:pl|pf|ul)display|(?:|ul)scoresort)(|\.[^=\s]*+)(=\S*|)(?=\s|\z)/', $v, $ms, PREG_SET_ORDER);
        foreach ($ms as $m) {
            $unfold = intval(substr($m[3], 1) ? : "0") === 0;
            if ($m[1] === "scoresort" && $m[2] === "" && $m[3] !== "") {
                $ss = ScoreInfo::parse_score_sort(substr($m[3], 1));
                if ($ss !== null) {
                    $view["pl"][] = "sort:[score {$ss}]";
                }
            } else if ($m[1] === "ulscoresort" && $m[2] === "" && $m[3] !== "") {
                $want = ScoreInfo::parse_score_sort(substr($m[3], 1));
                $uldisplay["scoresort"] = $want;
            } else if (($m[1] === "pldisplay" || $m[1] === "pfdisplay")
                       && $m[2] !== "") {
                $view[substr($m[1], 0, 2)][] = ($unfold ? "show:" : "hide:") . substr($m[2], 1);
            } else if ($m[1] === "uldisplay"
                       && preg_match('/\A\.[-a-zA-Z0-9_:]+\z/', $m[2])
                       && ($m[2] !== ".scoresort" || strlen($m[3]) > 1)) {
                $v = $m[2] === ".scoresort" ? substr($m[3], 1) : $unfold;
                $uldisplay[substr($m[2], 1)] = $v;
            }
        }
        foreach ($view as $report => $viewlist) {
            // apply author options first, so an explicit Authors state
            // overrides the authors they imply
            usort($viewlist, function ($a, $b) {
                return (int) !preg_match('/:(?:anonau|aufull)\z/', $a)
                    <=> (int) !preg_match('/:(?:anonau|aufull)\z/', $b);
            });
            self::parse_view($qreq, $report, join(" ", $viewlist));
        }
        if (!empty($uldisplay)) {
            self::change_uldisplay($qreq, $uldisplay);
        }
        return true;
    }

    /** @param Qrequest $qreq
     * @return array{ok:bool,sessioninfo:array}|JsonResult */
    static function setsession(Contact $user, $qreq) {
        // NB This is for POSTs; CSRF token required. Since empty users are
        // allowed, the endpoint is auth: false: we check the token explicitly.
        if (!$qreq->valid_token()) {
            return $user->conf->invalid_token_error($qreq);
        }
        assert($user === $qreq->user());
        $qreq->open_session();
        self::change_session($qreq, $qreq->v);
        return self::session_result($user, $qreq, true);
    }

    /** @param string $report
     * @param string|Qrequest $view */
    static function parse_view(Qrequest $qreq, $report, $view) {
        $search = new PaperSearch($qreq->user(), "NONE");
        $pl = new PaperList($report, $search, ["sort" => true], $qreq);
        $pl->apply_view_report_default(ViewCommand::ORIGIN_REPORT);
        $pl->apply_view_session($qreq);
        if ($view instanceof Qrequest) {
            $pl->apply_view_qreq($view);
        } else {
            $pl->parse_view($view, ViewCommand::ORIGIN_MAX);
        }
        $vd = join(" ", $pl->unparse_view(ViewCommand::ORIGIN_REPORT, false));
        if ($vd === "") {
            $qreq->unset_csession("{$report}display");
        } else if (strlen($vd) <= 16384) {
            // every list parses the saved view, so keep it short
            $qreq->set_csession("{$report}display", $vd);
        }
    }

    /** @param mixed $str
     * @return ?string */
    static function clean_ulscoresort($str) {
        return $str === "variance" || $str === "maxmin" ? $str : null;
    }

    /** @param string $key
     * @param list<string> $curl
     * @param int $pos
     * @return int|false */
    static function uldisplay_search($key, $curl, $pos = 0) {
        $len = strlen($key);
        $n = count($curl);
        while ($pos !== $n) {
            $x = $curl[$pos];
            if (str_starts_with($x, $key)
                && (strlen($x) === $len || $x[$len] === "=")) {
                return $pos;
            }
            ++$pos;
        }
        return false;
    }

    /** @param array<string,null|bool|string> $settings */
    static private function change_uldisplay(Qrequest $qreq, $settings) {
        $uld = [];
        foreach (preg_split('/\s++/', ContactList::uldisplay($qreq), -1, PREG_SPLIT_NO_EMPTY) as $s) {
            if (($eq = strpos($s, "=")) !== false) {
                $uld[substr($s, 0, $eq)] = substr($s, $eq);
            } else {
                $uld[$s] = "";
            }
        }
        foreach ($settings as $name => $setting) {
            if (($f = $qreq->conf()->review_field($name))) {
                $keys = [$f->short_id];
                if ($f->main_storage !== null && $f->main_storage !== $f->short_id) {
                    $keys[] = $f->main_storage;
                }
            } else {
                $keys = [$name];
            }
            foreach ($keys as $key) {
                unset($uld[$key]);
            }
            if ($name === "scoresort") {
                $setting = self::clean_ulscoresort($setting);
            }
            if ($setting) {
                $uld[$keys[0]] = is_string($setting) ? "={$setting}" : "";
            }
        }

        ksort($uld);
        $wantl = [];
        foreach ($uld as $k => $v) {
            $wantl[] = $k . $v;
        }
        $defaultl = explode(" ", trim(ContactList::uldisplay($qreq, true)));
        sort($defaultl);
        if ($wantl === $defaultl) {
            $qreq->unset_csession("uldisplay");
        } else if ($wantl === [] || $wantl === [""]) {
            $qreq->set_csession("uldisplay", " ");
        } else {
            $qreq->set_csession("uldisplay", " " . join(" ", $wantl) . " ");
        }
    }

    static function whoami(Contact $user, Qrequest $qreq) {
        $j = [
            "ok" => true,
            "email" => $user->email,
            "given_name" => $user->firstName,
            "family_name" => $user->lastName,
            "affiliation" => $user->affiliation
        ];
        $roles = UserStatus::unparse_roles_json($user->roles) ?? [];
        if (!$user->privChair
            && ($user->is_manager() || $user->is_track_manager())) {
            $roles[] = "manager";
        }
        if ($user->is_author()) {
            $roles[] = "author";
        }
        if ($user->has_review()) {
            $roles[] = "reviewer";
        }
        if (!empty($roles)) {
            $j["roles"] = $roles;
        }
        return $j;
    }

    /** @param string $s
     * @return ?string */
    static function clean_ftext($s) {
        // the only formats allowed are <0>, <1>, and clean <5>
        $fmt = Ftext::format($s);
        if ($fmt === null) {
            return "<0>{$s}";
        } else if ($fmt === 0 || $fmt === 1) {
            return $s;
        } else if ($fmt === 5
                   && ($h = CleanHtml::basic_clean(substr($s, 3))) !== null) {
            return "<5>{$h}";
        }
        return null;
    }

    static function stashmessages(Contact $user, Qrequest $qreq) {
        if (isset($qreq->smsg)
            && (strlen($qreq->smsg) < 10
                || strlen($qreq->smsg) > 64
                || !ctype_alnum($qreq->smsg))) {
            return JsonResult::make_parameter_error("smsg");
        }
        if (!isset($qreq->message_list)) {
            return JsonResult::make_missing_error("message_list");
        }
        $mlj = Json::decode_user($qreq->message_list, 16384);
        if (!is_array($mlj)) {
            return JsonResult::make_parameter_error("message_list");
        }
        $ml = [];
        foreach ($mlj as $mx) {
            $status = $mx->status ?? null;
            $message = $mx->message ?? "";
            if (!is_int($status)
                || $status < MessageSet::MIN_STATUS
                || $status > MessageSet::MAX_STATUS
                || !is_string($message)) {
                continue;
            }
            if ($message === "") {
                $ml[] = new MessageItem($status);
                continue;
            }
            $message = self::clean_ftext($message);
            if ($message === null) {
                continue;
            }
            $mi = new MessageItem($status, null, $message);
            // Only string landmarks are relevant
            if (isset($mx->landmark) && is_string($mx->landmark)) {
                $mi->landmark = $mx->landmark;
            }
            $ml[] = $mi;
        }
        if (empty($ml)) {
            return JsonResult::make_ok()->set("smsg", false);
        }
        $smsg = $qreq->smsg ?? base48_encode(random_bytes(6));
        self::store_smsg($qreq, $smsg, Ht::feedback_msg_content($ml));
        return (new JsonResult(200))->set("smsg", $smsg);
    }

    /** @param Qrequest $qreq
     * @param string $smsg
     * @param array{string,int} ...$mx */
    static function store_smsg($qreq, $smsg, ...$mx) {
        // `feedback_msg_content` and friends yield null for messages that render
        // empty; drop those so no null entry is stored
        $mx = array_values(array_filter($mx, function ($m) { return $m !== null; }));
        if (!empty($mx)) {
            $qreq->open_session();
            $smsgs = $qreq->gsession("smsg") ?? [];
            $smsgs[] = [$smsg, Conf::$now, ...$mx];
            $qreq->set_gsession("smsg", $smsgs);
        }
    }

    static function reauth(Contact $user, Qrequest $qreq) {
        return $user->authentication_checker($qreq, "api")->api();
    }
}
