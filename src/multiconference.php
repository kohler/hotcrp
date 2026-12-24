<?php
// multiconference.php -- HotCRP multiconference installations
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class Multiconference {
    /** @var array<string,?Conf> */
    static private $conf_cache;

    /** @param ?string $confid */
    static function init($confid = null) {
        global $Opt;

        $confid = $confid ?? $Opt["confid"] ?? null;
        if ($confid === null && PHP_SAPI !== "cli") {
            $nav = Navigation::get();
            if (($max = $Opt["multiconferenceAnalyzer"] ?? null)) {
                if (is_array($max)) {
                    foreach ($max as $ma) {
                        if (self::test_multiconference_analyzer($ma, $nav)) {
                            return;
                        }
                    }
                } else if (self::test_multiconference_analyzer($max, $nav)) {
                    return;
                }
            } else if ($nav->base_path !== "/") {
                $slash = strrpos($nav->base_path, "/", -2);
                $confid = substr($nav->base_path, $slash + 1, -1);
            }
        }

        if (!$confid) {
            $Opt["confid"] = "__unspecified__";
        } else if (preg_match('/\A[a-zA-Z0-9_][-a-zA-Z0-9_.]*\z/', $confid)) {
            $Opt["confid"] = $confid;
        } else {
            $Opt["__original_confid"] = $confid;
            $Opt["confid"] = "__invalid__";
        }
    }

    /** @param mixed $ma
     * @param NavigationState $nav
     * @return bool */
    static private function test_multiconference_analyzer($ma, $nav) {
        if (is_object($ma)) {
            $mao = $ma;
            $t = $ma->type;
            $match = $ma->match;
            $p = $sp = null;
        } else {
            $mao = null;
            $sp = strpos($ma, " ");
            $p = 0;
            if ($sp === 1 && $ma[0] !== "/") {
                $t = $ma[0];
                $p = 2;
                $sp = strpos($ma, " ", $p);
            } else {
                $t = "b";
            }
            if ($sp === false) {
                return false;
            }
            $match = substr($ma, $p, $sp - $p);
        }
        if ($t === "b") {
            $subject = $nav->base_absolute(true);
        } else if ($t === "h") {
            $subject = strtolower($nav->host);
        } else if ($t === "p") {
            $subject = $nav->base_path;
        } else if ($t === "P") {
            $subject = $nav->base_path . $nav->raw_page . $nav->path;
        } else if ($t === "a") {
            $subject = $nav->site_absolute(true) . $nav->raw_page . $nav->path;
        } else {
            return false;
        }
        if (!preg_match("\1\\A{$match}\1", $subject, $m)) {
            return false;
        }
        $confid = $mao ? $mao->confid ?? "\$1" : substr($ma, $sp + 1);
        if ($confid === "\$1") {
            $confid = $m[1] ?? "\$1";
        } else {
            for ($i = 1; isset($m[$i]); ++$i) {
                $confid = str_replace("\${$i}", $m[$i], $confid);
            }
        }
        if (!preg_match('/\A[a-zA-Z0-9_][-a-zA-Z0-9_.]*\z/', $confid)) {
            return false;
        }
        global $Opt;
        $Opt["confid"] = $confid;
        if ($mao && isset($mao->opt)) {
            foreach ($mao->opt as $k => $v) {
                $Opt[$k] = $v;
            }
        }
        return true;
    }


    /** @param ?string $root
     * @param string $confid
     * @return ?Conf */
    static function load_conf($root, $confid) {
        global $Opt;
        $save_opt = $Opt;
        '@phan-var array<string,mixed> $save_opt';
        $root = $root ?? SiteLoader::$root;
        $Opt = [];
        SiteLoader::read_options_file("{$root}/conf/options.php");
        $Opt["confid"] = $confid;
        if ($Opt["include"] ?? null) {
            SiteLoader::read_included_options($root);
        }
        $newconf = ($Opt["missing"] ?? null) ? null : new Conf($Opt, true);
        $Opt = $save_opt;
        return $newconf;
    }

    /** @param ?string $root
     * @param string $confid
     * @return ?Conf */
    static function get_conf($root, $confid) {
        if (self::$conf_cache === null) {
            self::$conf_cache = [];
            if (Conf::$main && ($xconfid = Conf::$main->confid)) {
                self::$conf_cache[SiteLoader::$root . "\0{$xconfid}"] = Conf::$main;
            }
        }
        $root = $root ?? SiteLoader::$root;
        $key = "{$root}\0{$confid}";
        if (!array_key_exists($key, self::$conf_cache)) {
            self::$conf_cache[$key] = self::load_conf($root, $confid);
        }
        return self::$conf_cache[$key];
    }

    static function trim_conf_cache() {
        if (!empty(self::$conf_cache) && count(self::$conf_cache) > 400) {
            self::$conf_cache = null;
        }
    }


    /** @param 401|403|404|array{title?:string,link?:bool,action_bar?:string}|Qrequest|MessageItem|FailureReason|string|null ...$arg
     * @return never */
    static function fail(...$arg) {
        global $Opt;

        $qreq = null;
        $mis = [];
        $title = "";
        $status = 404;
        $link = null;
        $action_bar = "";
        $fr = null;
        foreach ($arg as $x) {
            if ($x === null) {
                // skip
            } else if (is_int($x)) {
                $status = $x;
            } else if (is_string($x)) {
                $mis[] = MessageItem::error($x);
            } else if ($x instanceof MessageItem) {
                $mis[] = $x;
            } else if ($x instanceof Qrequest) {
                $qreq = $x;
            } else if ($x instanceof FailureReason) {
                assert(!$fr);
                $fr = $x;
                if (PHP_SAPI !== "cli"
                    && $qreq->page() !== "api"
                    && !friendly_boolean($_GET["ajax"] ?? null)) {
                    $fr->set("expand", true);
                }
                array_push($mis, ...$fr->message_list());
            } else {
                assert(is_array($x));
                $title = $x["title"] ?? $title;
                $link = $x["link"] ?? $link;
                $action_bar = $x["action_bar"] ?? $action_bar;
            }
        }

        $maintenance = $Opt["maintenance"] ?? null;
        if ($maintenance && empty($mis)) {
            $status = 503;
            $title = "Maintenance";
            $mis[] = MessageItem::error(Ftext::concat("<0>The site is down for maintenance. ", is_string($maintenance) ? $maintenance : "<0>Please check back later."));
            $link = false;
        }

        $qreq = $qreq ?? Qrequest::$main_request ?? Qrequest::make_minimal();
        if (!$qreq->conf) {
            Conf::set_main_instance(Conf::$main ?? new Conf($Opt, false));
            $qreq->set_conf(Conf::$main);
        }
        if ($link === false) {
            $qreq->set_user(null);
        }

        // print message
        if (PHP_SAPI === "cli" && Navigation::$test_mode <= 0) {
            fwrite(STDERR, MessageSet::feedback_text($mis));
            exit(1);
        }

        if ($qreq->page() === "api" || ($_GET["ajax"] ?? null)) {
            Navigation::http_response_code($status);
            Navigation::header("Content-Type: application/json; charset=utf-8");
            $j = ["ok" => false, "message_list" => $mis];
            if ($maintenance && $status === 503) {
                $j["maintenance"] = true;
            }
            echo json_encode_db($j), "\n";
            Navigation::complete();
        }

        Navigation::http_response_code($status);
        $qreq->print_header($title, "", [
            "action_bar" => $action_bar, "body_class" => "body-error"
        ]);
        $mis[0] = $mis[0] ?? MessageItem::error("<0>Internal error");
        if ($link && $mis[0]->status >= 2 && $qreq->page() !== "index") {
            if (!is_string($link)) {
                $link = Conf::$main->hoturl("index");
            }
            $mis[] = MessageItem::plain("<5><a href=\"" . htmlspecialchars($link) . "\">" . htmlspecialchars(Conf::$main->short_name) . " main site</a>");
        }
        echo '<div class="msg mx-auto msg-error">', MessageSet::feedback_html($mis), '</div>';
        $qreq->print_footer();
        Navigation::complete();
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param array $rest
     * @return never */
    static function fail_user_disabled($user, $qreq, $rest = []) {
        $args = [new FmtArg("email", $user->email, 0)];
        if ($user->is_deleted()) {
            $e = "account_deleted";
            $t = "Account deleted";
        } else if ($user->is_empty()) {
            $e = "signin_required";
            $t = "";
            $args[] = new FmtArg("url", $user->conf->hoturl("signin"), 0);
            $args[] = new FmtArg("expand", true);
        } else {
            $e = "account_disabled";
            $t = "Account disabled";
        }
        $rest["title"] = $rest["title"] ?? $t;
        $rest["link"] = $rest["link"] ?? true;
        Multiconference::fail($qreq, 403, $rest, $user->conf->_i($e, ...$args));
    }

    /** @return string */
    static private function nonexistence_error() {
        if (PHP_SAPI === "cli") {
            return "Conference ID missing, `-n CONFID` required";
        }
        return "Conference not found";
    }

    static function fail_bad_options() {
        global $Opt;
        $qreq = null;
        if (isset($Opt["multiconferenceFailureCallback"])
            && PHP_SAPI !== "cli") {
            $qreq = Qrequest::make_minimal();
            call_user_func($Opt["multiconferenceFailureCallback"], "options", $qreq);
        }

        $errors = [];
        $confid = $Opt["confid"] ?? null;
        $multiconference = $Opt["multiconference"] ?? null;
        $missing = [];
        $invalid = false;
        foreach ($Opt["missing"] ?? [] as $x) {
            if (strpos($x, "__invalid__") !== false) {
                $invalid = true;
            } else if (strpos($x, "__unspecified__") === false) {
                $missing[] = $x;
            }
        }

        if (PHP_SAPI === "cli") {
            if ($missing) {
                array_push($errors, ...array_map(function ($s) {
                    if (!file_exists($s)) {
                        return "{$s}: Configuration file not found";
                    } else {
                        return "{$s}: Unable to load configuration file";
                    }
                }, $missing));
            } else if ($invalid) {
                $errors[] = "Invalid conference specified with `-n`";
            } else if ($multiconference && $confid === "__unspecified__") {
                if ($Opt["__no_main"] ?? false) {
                    return; // not necessarily an error
                }
                $errors[] = self::nonexistence_error();
            } else {
                $errors[] = "Unable to load HotCRP";
            }
        } else {
            if (!($Opt["loaded"] ?? null)) {
                $main_options = defined("HOTCRP_OPTIONS") ? HOTCRP_OPTIONS : SiteLoader::$root . "/conf/options.php";
                if (!file_exists($main_options)) {
                    $errors[] = "HotCRP has been installed, but not yet configured. You must run `lib/createdb.sh` to create a database for your conference. See `README.md` for further guidance.";
                } else {
                    $errors[] = "HotCRP was unable to load. A system administrator must fix this problem.";
                }
            } else if ($multiconference && $confid === "__unspecified__") {
                $errors[] = self::nonexistence_error();
            } else {
                if ($multiconference) {
                    $errors[] = "The “{$confid}” conference does not exist. Check your URL to make sure you spelled it correctly.";
                } else if (!empty($missing)) {
                    $errors[] = "Unable to load configuration file";
                }
            }
        }

        Multiconference::fail($qreq, ["link" => false], ...$errors);
    }

    /** @return never */
    static function fail_bad_database(Conf $conf) {
        $qreq = null;
        if (($mfc = $conf->opt("multiconferenceFailureCallback"))
            && PHP_SAPI !== "cli") {
            $qreq = Qrequest::make_minimal();
            call_user_func($mfc, "database", $qreq);
        }
        $confid = $conf->opt("confid");
        $multiconference = $conf->opt("multiconference");
        $cp = $conf->dbparams;
        // A missing conference is 404 and unremarkable; anything else is a
        // server problem (503), and logged so someone notices
        $nonexistent = $multiconference
            && ($confid === "__unspecified__"
                || !$cp
                || $cp->missing());
        $errors = [];
        if ($nonexistent) {
            $status = 404;
            $errors[] = $confid === "__unspecified__"
                ? self::nonexistence_error()
                : "The “{$confid}” conference does not exist. Check your URL to make sure you spelled it correctly.";
        } else {
            $status = 503;
            if ($cp && $cp->transient()) {
                $errors[] = "The site is temporarily unavailable. Please try again in a few minutes.";
            } else {
                $errors[] = "HotCRP was unable to connect to its database. A system administrator must fix this problem.";
                if (defined("HOTCRP_TESTHARNESS")) {
                    $errors[] = "You may need to run `lib/createdb.sh -c test/options.php` to create the database.";
                }
            }
            if (!$cp) {
                error_log("Unable to connect to database: no database configuration");
            } else {
                $error = $cp->connect_error !== "" ? $cp->connect_error : "(unknown)";
                error_log("Unable to connect to database {$cp->sanitized_dsn()}: {$cp->connect_errno} {$error}");
            }
        }
        Multiconference::fail($qreq, $status, ["link" => false], ...$errors);
    }

    /** @param Throwable $ex
     * @suppress PhanUndeclaredProperty
     * @deprecated */
    static function batch_exception_handler($ex) {
        return BatchProcess::exception_handler($ex);
    }
}
