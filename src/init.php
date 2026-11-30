<?php
// init.php -- HotCRP initialization (test or site)
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

declare(strict_types=1);
const HOTCRP_VERSION = "3.5";

// All positive review types must be 1 digit
const REVIEW_META = 5;
const REVIEW_PRIMARY = 4;
const REVIEW_SECONDARY = 3;
const REVIEW_PC = 2;
const REVIEW_EXTERNAL = 1;
const REVIEW_REQUEST = -1;
const REVIEW_REFUSAL = -2;

const CONFLICT_MAXUNCONFLICTED = 1;
const CONFLICT_PCMASK = 31;
const CONFLICT_AUTHOR = 32;
const CONFLICT_CONTACTAUTHOR = 64;

const DTYPE_SUBMISSION = 0;
const DTYPE_FINAL = -1;
const DTYPE_COMMENT = -2;
const DTYPE_EXPORT = -3;
const DTYPE_INVALID = -4;

const VIEWSCORE_EMPTY = -3;         // score no one can see; see also reviewViewScore
const VIEWSCORE_ADMINONLY = -2;
const VIEWSCORE_REVIEWERONLY = -1;
const VIEWSCORE_PC = 0;
const VIEWSCORE_REVIEWER = 1;
const VIEWSCORE_AUTHORDEC = 2;
const VIEWSCORE_AUTHOR = 3;
const VIEWSCORE_EMPTYBOUND = 4;     // bound that can see nothing

const NAME_E = 1;   // include email
const NAME_B = 2;   // always put email in angle brackets
const NAME_EB = 3;  // NAME_E + NAME_B
const NAME_P = 4;   // return email or "[No name]" instead of empty string
const NAME_L = 8;   // "last, first"
const NAME_I = 16;  // first initials instead of first name
const NAME_S = 32;  // "last, first" according to conference preference
const NAME_U = 64;  // unaccented
const NAME_MAILQUOTE = 128; // quote name by RFC822
const NAME_A = 256; // affiliation
const NAME_PARSABLE = 512; // `last, first` if `first last` would be ambiguous

const TAG_REGEX_NOTWIDDLE = '[a-zA-Z@*_:.][-+a-zA-Z0-9@*_:.\/]*+(?:\?|!(?!=))*+';
const TAG_REGEX = '~?~?' . TAG_REGEX_NOTWIDDLE;
const TAG_MAXLEN = 80;
const TAG_INDEXBOUND = 2147483646.0;

const USER_SLICE = 1;

global $Conf;

require_once("siteloader.php");
require_once(SiteLoader::resolve("lib/navigation.php"));
require_once(SiteLoader::resolve("lib/polyfills.php"));
require_once(SiteLoader::resolve("lib/base.php"));
require_once(SiteLoader::resolve("lib/redirect.php"));
require_once(SiteLoader::resolve("lib/dbl.php"));
require_once(SiteLoader::resolve("src/helpers.php"));
require_once(SiteLoader::resolve("src/conference.php"));
require_once(SiteLoader::resolve("src/contact.php"));
Conf::set_current_time();
if (defined("HOTCRP_TESTHARNESS")) {
    Navigation::$test_mode = 1;
}
if (PHP_SAPI === "cli") {
    set_exception_handler("BatchProcess::exception_handler");
    ini_set("error_log", "");
    if (function_exists("pcntl_signal")) {
        pcntl_signal(SIGPIPE, SIG_DFL);
    }
    if (getenv("HOTCRP_BATCHMODE") === "background") {
        BatchProcess::detach();
    }
}


// Set locale to C (so that, e.g., strtolower() on UTF-8 data doesn't explode)
setlocale(LC_COLLATE, "C");
setlocale(LC_CTYPE, "C");

// Don't want external entities parsed by default
if (PHP_VERSION_ID < 80000
    && function_exists("libxml_disable_entity_loader")) {
    /** @phan-suppress-next-line PhanDeprecatedFunctionInternal */
    libxml_disable_entity_loader(true);
}


/** @param callable(mixed):bool $callback
 * @param ?callable(string,string):mixed $parser */
function expand_json_includes_callback($includelist, $callback, $parser = null) {
    $includes = [];
    foreach (is_array($includelist) ? $includelist : [$includelist] as $k => $v) {
        if ($v === null || $v === false || $v === "") {
            continue;
        }
        $expandable = null;
        if (is_string($v)) {
            $vl = strlen($v);
            $vc = $v[0];
            if ($vc === "@") {
                $expandable = substr($v, 1);
            } else if ($vc !== "{"
                       && ($vc !== "[" || ($v[$vl-1] !== "]" && !ctype_space($v[$vl-1])))
                       && !ctype_space($vc)
                       && strpos($v, "::") === false) {
                $expandable = $v;
            }
        }
        if ($expandable !== null) {
            foreach (SiteLoader::expand_includes(null, $expandable) as $f) {
                if (($x = file_get_contents($f)))
                    $includes[] = [$x, $f];
            }
        } else {
            $includes[] = [$v, "entry {$k}"];
        }
    }
    foreach ($includes as $xentry) {
        list($entry, $landmark) = $xentry;
        if (is_string($entry)) {
            $x = json_decode($entry);
            if ($x === null && json_last_error()) {
                $x = ($parser ? call_user_func($parser, $entry, $landmark) : null)
                    ?? Json::decode($entry);
                if ($x === null) {
                    error_log("{$landmark}: Invalid JSON: " . Json::last_error_msg());
                }
            }
            $entry = $x;
        }
        foreach (is_array($entry) ? $entry : [$entry] as $k => $v) {
            if ($v === null || $v === false) {
                continue;
            }
            if (is_object($v)) {
                $v->__source_order = ++Conf::$next_xt_source_order;
            }
            /** @phan-suppress-next-line PhanParamTooManyCallable */
            if (!call_user_func($callback, $v, $k, $landmark)) {
                $pfx = Conf::$main ? Conf::$main->dbname . ": " : "";
                error_log("{$pfx}{$landmark}: Invalid expansion " . json_encode($v) . "\n" . debug_string_backtrace());
            }
        }
    }
}


/** @param ?string $config_file
 * @param ?string $confid
 * @return Conf */
function initialize_conf($config_file = null, $confid = null) {
    global $Opt;
    $Opt = $Opt ?? [];
    if (!($Opt["loaded"] ?? null)) {
        SiteLoader::read_main_options($config_file, $confid);
    }
    if (!empty($Opt["missing"])) {
        Multiconference::fail_bad_options();
    }

    // set global options
    if (!empty($Opt["dbLogQueries"])) {
        Dbl::log_queries($Opt["dbLogQueries"], $Opt["dbLogQueryFile"] ?? null);
    }
    if (!($Opt["memoryLimit"] ?? null) && ini_get_bytes("memory_limit") < (128 << 20)) {
        $Opt["memoryLimit"] = "128M";
    }
    if ($Opt["memoryLimit"] ?? null) {
        ini_set("memory_limit", $Opt["memoryLimit"]);
    }

    // create the conference
    if (!($Opt["__no_main"] ?? false)) {
        if (!Conf::$main) {
            Conf::set_main_instance(new Conf($Opt, true));
        }
        if (!Conf::$main->dblink) {
            Multiconference::fail_bad_database(Conf::$main);
        }
    }

    return Conf::$main;
}


/** @param Conf $conf
 * @param NavigationState $nav
 * @return Qrequest */
function initialize_request($conf, $nav) {
    // check PHP suffix
    if (($php_suffix = $conf->opt("phpSuffix")) !== null) {
        $nav->set_php_suffix($php_suffix);
    }

    // maybe redirect to base or to https
    if ($nav->above_base) {
        Navigation::redirect_absolute($nav->self());
    } else if ($conf->opt("redirectToHttps") && $nav->protocol === "http://") {
        $nav->redirect_http_to_https($conf->opt("allowLocalHttp"));
    }

    // collect $qreq
    $qreq = Qrequest::make_global($nav);
    $qreq->set_conf($conf);
    Qrequest::set_main_request($qreq);

    // check method
    $method = $qreq->method();
    $page = $qreq->page();
    if ($method !== "GET"
        && $method !== "POST"
        && $method !== "HEAD"
        && ($page !== "api" || $method !== "DELETE")) {
        Navigation::complete(405 /* Method Not Allowed */);
    }

    // mark as already expired to discourage caching, but allow the browser
    // to cache for history buttons
    Navigation::header("Cache-Control: max-age=0,must-revalidate,private");

    // set up Content-Security-Policy if appropriate
    $conf->emit_security_headers();
    if ($page !== "api" && $page !== ".well-known") {
        $conf->emit_browser_security_headers($qreq);
    }

    return $qreq;
}


/** @param Qrequest $qreq
 * @param int $uindex
 * @param int $nusers
 * @param bool $cookie */
function initialize_user_redirect($qreq, $uindex, $nusers, $cookie) {
    $nav = $qreq->navigation();
    if ($nav->page === "api") {
        if ($nusers === 0) {
            $jr = JsonResult::make_error(401, "<0>You have been signed out");
        } else {
            $jr = JsonResult::make_error(400, "<0>Bad user specification");
        }
        $jr->complete();
    } else if ($qreq->is_getlike()) {
        $page = $nav->base_absolute();
        if ($nusers > 0) {
            $page = "{$page}u/{$uindex}/";
        }
        if ($nav->page !== "index" || $nav->path !== "") {
            $page = "{$page}{$nav->raw_page}{$nav->path}";
        }
        $page .= $nav->query;
        if ($cookie) {
            $qreq->set_cookie("hc-uredirect-" . Conf::$now, $page, Conf::$now + 20);
        }
        Navigation::redirect_absolute($page);
    } else {
        Conf::$main->error_msg("<0>You have been signed out from this account");
    }
}

/** @param Qrequest $qreq
 * @param int $uindex */
function initialize_user_preferred_uindex($qreq, $uindex) {
    $qs = $qreq->qsession();
    $uchoice = [];
    foreach ($qs->get("uchoice") ?? [] as $k => $v) {
        if ($v[1] + 5184000 /* 60 days */ > Conf::$now) {
            $uchoice[$k] = $v;
        }
    }
    if (($skey = $qreq->conf()->session_key)) {
        if ($uindex === 0) {
            unset($uchoice[$skey]);
        } else {
            $uchoice[$skey] = [$uindex, Conf::$now];
        }
    }
    if (empty($uchoice)) {
        $qs->unset("uchoice");
    } else {
        $qs->set("uchoice", $uchoice);
    }
}

/** @param Qrequest $qreq
 * @param ?array{bearer?:bool,viewer?:bool} $kwarg
 * @return ?Contact */
function initialize_user($qreq, $kwarg = null) {
    $conf = $qreq->conf();

    // check for bearer token - currently only reached from /api pages
    if (($kwarg["bearer"] ?? false)
        && ($htauth = $qreq->raw_header("HTTP_AUTHORIZATION"))
        && substr_compare($htauth, "bearer", 0, 6, true) === 0
        && (strlen($htauth) === 6 || ctype_space($htauth[6]))) {
        $user = $token = null;
        $salt = trim(substr($htauth, 6));
        if (strlen($salt) > 20 && ctype_alnum(substr($salt, 4))) {
            if (str_starts_with($salt, "hcT_")) {
                $token = TokenInfo::find_from($salt, $conf, true);
            } else if (str_starts_with($salt, "hct_")) {
                $token = TokenInfo::find_from($salt, $conf, false)
                    ?? /* XXX backward compat */ TokenInfo::find_from("hcT_" . substr($salt, 4), $conf, true);
            }
        }
        if ($token
            && $token->capabilityType === TokenInfo::BEARER
            && $token->is_active()) {
            $user = $token->local_user();
            if ($user && !Authorization_Token::check_allow_if($token, $user)) {
                $user = null;
            }
        }
        if (!$user) {
            JsonResult::make_error(401, "<0>Unauthorized")
                ->set_header($conf->www_authenticate_header("invalid_token", $qreq))
                ->complete();
        }
        $qreq->approve_token(); // the bearer token counts as explicit authorization
        $qreq->set_bearer_token($token);
        $qreq->set_qsession(MemoryQsession::make($salt, ["u" => $user->email]));
        $user->set_bearer_authorized();
        if (($scope = $token->data("scope")) && is_string($scope)) {
            $user->set_scope($scope);
        }
        $ucounter = $user->contact_counter_for($token->is_cdb, $token->contactId);
        $allow = $ucounter->api_account();
        $ucounter->api_ratelimit_headers();
        if (!$allow) {
            $ucounter->api_fail()->complete();
        }
        $token->update_use(86400)->update(); // mark use once a day
        $muser = $user->activate($qreq, true);
        $qreq->set_user($muser);
        if ($kwarg["viewer"] ?? true) {
            $conf->set_viewer($muser);
        }
        return $muser;
    }

    // set up session
    set_session_name($conf);
    $sn = session_name();

    // check CSRF token, using old value of session ID
    if ($qreq->post && $sn && isset($_COOKIE[$sn])) {
        $sid = $_COOKIE[$sn];
        $l = strlen($qreq->post);
        if ($l >= 8 && hash_equals(substr($sid, strlen($sid) > 16 ? 8 : 0, $l), $qreq->post)) {
            $qreq->approve_token();
        }
    }
    $qsessionf = $conf->opt["qsessionFunction"] ?? "+PHPQsession";
    if (str_starts_with($qsessionf, "+")) {
        $class = substr($qsessionf, 1);
        $qreq->set_qsession(new $class($conf, $qreq));
    } else if ($qsessionf) {
        $qreq->set_qsession(call_user_func($qsessionf, $conf, $qreq));
    }
    $qreq->qsession()->maybe_open($conf);

    // determine desired account
    $us = Contact::session_emails($qreq);
    $nus = count($us);
    $uindex = 0;
    $reqemail = $_GET["i"] ?? "";

    $nav = $qreq->navigation();
    if (str_starts_with($nav->shifted_path, "u/")) {
        // use explicit account index
        $s = substr($nav->shifted_path, 2, -1);
        if (ctype_digit($s)) {
            $uindex = (int) $s;
        } else if (($e = $conf->opt["publicUserPaths"][$s] ?? null)) {
            $us = [$e];
            $nus = 1;
            $uindex = 0;
        } else {
            $uindex = -1;
        }
    } else if ($nus > 1) {
        // no explicit account index, but a choice among accounts
        if ($reqemail !== "") {
            while ($uindex !== $nus
                   && strcasecmp($us[$uindex], $reqemail) !== 0) {
                ++$uindex;
            }
        } else if (($sinfo = $qreq->qsession()->get2("uchoice", $conf->session_key))
                   && $sinfo[1] + 5184000 /* 60 days */ > Conf::$now
                   && $sinfo[0] < $nus
                   && $us[$sinfo[0]] !== "") {
            $uindex = $sinfo[0];
            initialize_user_preferred_uindex($qreq, $uindex);
        }
        if ($uindex < $nus
            && !in_array($nav->page, ["api", "scripts", "stylesheets", "images", "cacheable", ".well-known"], true)
            && ($qreq->method() === "GET" || $qreq->method() === "HEAD")) {
            // redirect to `/u` version
            $nav->query = preg_replace('/[?&;]i=[^&;]++/', '', $nav->query);
            if (str_starts_with($nav->query, "&")) {
                $nav->query = "?" . substr($nav->query, 1);
            }
            initialize_user_redirect($qreq, $uindex, count($us), !isset($_GET["i"]));
        }
    }

    $uemail = $us[$uindex] ?? "";

    // maybe redirect if bogus account index
    if ($uemail === "" && ($uindex !== 0 || $nus !== 0)) {
        $auindex = 0;
        while ($auindex !== $nus && $us[$auindex] === "") {
            ++$auindex;
        }
        initialize_user_redirect($qreq, $auindex, $nus, false);
    }

    // warn if requested different account
    if ($reqemail !== ""
        && $uemail !== ""
        && strcasecmp($reqemail, $uemail) !== 0) {
        $conf->error_msg("<5>You are signed in as " . htmlspecialchars($uemail) . ", not " . htmlspecialchars($reqemail) . ". " . $conf->hotlink("Add account", "signin", ["email" => $reqemail]));
    }

    // potentially mark preferred account index for this conference
    // (garbage collect after 60 days)
    if ($nus > 1
        && $uemail !== ""
        && ($referrer = $qreq->raw_header("HTTP_REFERER")) !== null
        && str_starts_with($referrer, $nav->server . $nav->base_path)
        && str_ends_with($referrer, $nav->raw_page . $nav->path . $nav->query)) {
        initialize_user_preferred_uindex($qreq, $uindex);
    }

    // look up and activate user
    $muser = ($conf->fresh_user_by_email($uemail)
              ?? Contact::make_email_cflags($conf, $uemail, 0))
        ->activate($qreq, true, $uindex);
    $conf->set_viewer($muser);
    $qreq->set_user($muser);

    // author view capability pages should not be indexed
    if ($muser->email === ""
        && $muser->author_view_capability_paper_ids()
        && !$conf->opt("allowIndexPapers")) {
        Navigation::header("X-Robots-Tag: noindex, noarchive");
    }

    // exit early if no session
    if (!$qreq->qsid()) {
        return $muser;
    }

    // if bounced through login, add post data
    $login_bounce = $qreq->gsession("login_bounce");
    if (isset($login_bounce[4])
        && $login_bounce[4] <= Conf::$now) {
        $qreq->unset_gsession("login_bounce");
        $login_bounce = null;
    }
    if ($login_bounce !== null
        && $login_bounce[0] === $conf->session_key
        && !$muser->is_empty()) {
        if ($login_bounce[2] !== "index"
            && $login_bounce[2] === $nav->page) {
            foreach ($login_bounce[3] as $k => $v) {
                if (!isset($qreq[$k]))
                    $qreq->set_req($k, $v);
            }
            $qreq->set_annex("after_login", true);
        }
        $qreq->unset_gsession("login_bounce");
    }

    // remember recent addresses in session
    $addr = $qreq->raw_header("REMOTE_ADDR");
    if ($addr
        && (!$muser->is_empty() || $qreq->has_gsession("addrs"))) {
        $addrs = $qreq->gsession("addrs");
        if (!is_array($addrs) || empty($addrs)) {
            $addrs = [];
        }
        if (($addrs[0] ?? null) !== $addr) {
            $naddrs = [$addr];
            foreach ($addrs as $a) {
                if ($a !== $addr && count($naddrs) < 5)
                    $naddrs[] = $a;
            }
            $qreq->set_gsession("addrs", $naddrs);
        }
    }

    return $muser;
}
