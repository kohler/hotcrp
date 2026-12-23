<?php
// login.php -- HotCRP login helpers
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

class LoginHelper {
    /** @var bool */
    const DEBUG = false;

    static function check_http_auth(Contact $user, Qrequest $qreq) {
        $conf = $user->conf;
        assert($conf->opt("httpAuthLogin") !== null);

        // if user signed out of HTTP authentication, send a reauth request
        if ($qreq->has_gsession("reauth")) {
            $qreq->unset_gsession("reauth");
            Navigation::http_response_code(401 /* Unauthorized */);
            if (is_string($conf->opt("httpAuthLogin"))) {
                Navigation::header("WWW-Authenticate: " . $conf->opt("httpAuthLogin"));
            } else {
                Navigation::header("WWW-Authenticate: Basic realm=\"HotCRP\"");
            }
            Navigation::complete();
        }

        // if user is still valid, OK
        if ($user->has_account_here()) {
            return;
        }

        // check HTTP auth
        if (!isset($_SERVER["REMOTE_USER"]) || !$_SERVER["REMOTE_USER"]) {
            Navigation::http_response_code(401 /* Unauthorized */);
            $qreq->print_header("Error", "home", ["body_class" => "body-error"]);
            $conf->feedback_msg([
                MessageItem::error("<0>Authentication required"),
                MessageItem::inform("<0>This site is using HTTP authentication to manage its users, but you have not provided authentication data. This usually indicates a server configuration error.")
            ]);
            $qreq->print_footer();
            Navigation::complete();
        }
        $qreq->email = $_SERVER["REMOTE_USER"];

        $info = self::login_info($conf, $qreq); // XXX
        if ($info["ok"]) {
            $qreq->redirect($info["redirect"] ?? "");
        } else {
            Navigation::http_response_code(401 /* Unauthorized */);
            $qreq->print_header("Error", "home", ["body_class" => "body-error"]);
            $conf->feedback_msg([
                MessageItem::error("<0>Authentication error"),
                MessageItem::inform("<0>This site is using HTTP authentication to manage its users. You have provided incorrect authentication data.")
            ]);
            $qreq->print_footer();
            Navigation::complete();
        }
    }

    /** Trim the requested email. */
    static private function clean_email(Qrequest $qreq) {
        if (isset($qreq->email)) {
            $qreq->email = simplify_whitespace($qreq->email);
        }
    }

    /** Look up the account for `$qreq->email`. Under external login, the
     * account must be the one named by the authenticated username.
     * @param ?list<string> $keys
     * @return array{ok:true,user:Contact}|array{ok:false} */
    static private function user_lookup(Conf $conf, Qrequest $qreq, $keys = null) {
        if (!isset($qreq->email) || $qreq->email === "") {
            return ["ok" => false, "email" => true, "noemail" => true];
        }
        $u = $conf->user_by_email($qreq->email);
        if (!$u) {
            $keys = $keys ?? ["email", "firstName", "first", "lastName", "last", "name", "affiliation", "country"];
            // maybe include preferredEmail
            $lt = $conf->login_type();
            if ($lt === "htauth") {
                if (!validate_email($qreq->email)
                    && ($domain = $conf->opt("defaultEmailDomain"))
                    && validate_email("{$qreq->email}@{$domain}")) {
                    $qreq->preferredEmail = "{$qreq->email}@{$domain}";
                    $keys[] = "preferredEmail";
                }
            } else if ($lt === "ldap") {
                $keys[] = "preferredEmail";
            }
            $u = Contact::make_keyed($conf, $qreq->subset_as_array(...$keys));
            // A contactdb identity outranks request-supplied props
            if (($cdbu = $u->cdb_user())) {
                $u->import_prop($cdbu, $cdbu->is_placeholder() ? 2 : 0);
            }
        }
        if ($conf->external_login()
            && strcasecmp($u->email, $qreq->email) !== 0) {
            return ["ok" => false, "email" => true, "invalidemail" => true];
        }
        return ["ok" => true, "user" => $u];
    }

    /** @return array{ok:true,user:Contact}|array{ok:false} */
    static function login_info(Conf $conf, Qrequest $qreq) {
        assert($qreq->valid_post());

        $lt = $conf->login_type();
        if ($lt === "none" || $lt === "oauth") {
            return ["ok" => false, "nologin" => true];
        }

        // The web server has already authenticated an htauth username, so
        // it is used as is
        if ($lt !== "htauth") {
            self::clean_email($qreq);
        }

        // LDAP login precedes validation (to set $qreq components)
        if ($lt === "ldap") {
            $info = LdapLogin::ldap_login_info($conf, $qreq);
        } else {
            $info = ["ok" => true];
        }

        // look up user
        if ($info["ok"]) {
            $info = self::user_lookup($conf, $qreq);
        }

        // check password or connect to external login service
        if ($info["ok"]) {
            /** @phan-suppress-next-line PhanTypePossiblyInvalidDimOffset */
            $user = $info["user"];
            if ($conf->external_login()) {
                $info = self::check_external_login($user);
            } else {
                $info = $user->check_password_info(trim((string) $qreq->get_b("password")));
            }
        }

        return $info;
    }

    /** @param Contact $user
     * @return array{ok:true,user:Contact}|array{ok:false,disabled?:true,email?:true} */
    static function check_external_login($user) {
        // External identities must be printable ASCII without quotes or
        // angle brackets
        if (!preg_match('/\A[\x21\x23-\x3B\x3D\x3F-\x7E]+\z/', $user->email)) {
            return ["ok" => false, "email" => true, "invalidemail" => true];
        }
        if ($user->contactdb_disabled()) {
            return ["ok" => false, "disabled" => true, "email" => true];
        }
        if (!$user->contactId) {
            // Contact::SAVE_SELF_REGISTER checks allow_self_register
            $user->store(Contact::SAVE_ANY_EMAIL | Contact::SAVE_SELF_REGISTER);
        }
        if ((!$user->contactId || $user->is_placeholder())
            && !$user->allow_self_register()) {
            return ["ok" => false, "email" => true, "noaccount" => true];
        } else if ($user->is_disabled()) {
            $key = $user->is_deleted() ? "deleted" : "disabled";
            return ["ok" => false, $key => true, "email" => true];
        }
        return ["ok" => true, "user" => $user];
    }

    /** @param array{ok:true,user:Contact}|array{ok:false} $info
     * @return array{ok:true,user:Contact,redirect:string,firstuser?:true}|array{ok:false} */
    static function login_complete($info, Qrequest $qreq) {
        if (!$info["ok"]) {
            foreach ($info["usec"] ?? [] as $use) {
                $use->store($qreq);
            }
            return $info;
        }

        assert($info["ok"] && $info["user"]);
        $luser = $info["user"];

        // mark activity
        $xuser = $luser->contactId ? $luser : $luser->cdb_user();
        $xuser->mark_login();

        // store authentication and theme
        $qs = $qreq->qsession();
        $qs->open_new_sid();
        $ui = UserSecurityEvent::session_user_add($qs, $xuser->email);
        foreach ($info["usec"] ?? [] as $use) {
            $use->set_email($xuser->email)->store($qreq);
        }
        UpdateSession::apply_theme($qs, $ui, $xuser->theme());

        // activate
        $user = $xuser->activate($qreq, false);
        $qreq->unset_csession("password_reset");

        $nav = $qreq->navigation();
        $url = $nav->server . $nav->base_path;
        if ($qreq->has_gsession("us")) {
            $url .= "u/{$ui}/";
        }
        $url .= "?postlogin=1";
        if ($qreq->redirect !== null && $qreq->redirect !== "1") {
            $url .= "&redirect=" . urlencode($qreq->redirect);
        }

        $info["user"] = $user;
        $info["redirect"] = $url;
        if (self::check_setup_phase($user)) {
            $info["firstuser"] = true;
        }
        return $info;
    }

    /** Potentially make the conference’s first user its administrator
     * (only if no contactdb and no existing admin). Ends setup phase.
     * @return bool */
    static function check_setup_phase(Contact $user) {
        $conf = $user->conf;
        if (!$conf->setting("setupPhase")) {
            return false;
        }
        $created = !$conf->contactdb()
            && $conf->fetch_ivalue("select exists (select * from ContactInfo where roles!=0 and (roles&?)!=0) from dual", Contact::ROLE_ADMIN | Contact::ROLE_CHAIR) === 0;
        if ($created) {
            $u = $user->ensure_account_here();
            $u->save_roles(($u->roles & Contact::ROLE_DBMASK) | Contact::ROLE_ADMIN, null);
            SiteURL_SettingParser::record_site_url($user);
        }
        $conf->save_setting("setupPhase", null);
        return $created;
    }

    static function check_postlogin(Contact $user, Qrequest $qreq) {
        // Check for the cookie
        if (!$qreq->has_gsession("v")) {
            $user->conf->feedback_msg([
                MessageItem::error($user->conf->_i("session_failed_error"))
            ]);
            return;
        }

        // Go places
        if ($qreq->redirect
            && ($url = $user->conf->qreq_redirect_url($qreq))) {
            $where = $url;
        } else if (($login_bounce = $qreq->gsession("login_bounce"))
                   && $login_bounce[0] === $user->conf->session_key) {
            $where = $login_bounce[1];
        } else {
            $qreq->set_csession("freshlogin", true);
            $where = $user->conf->hoturl("index");
        }
        $qreq->redirect($where);
    }


    /** @return array{ok:true,user:Contact,mailtemplate:string}|array{ok:false,email?:true} */
    static function new_account_info(Conf $conf, Qrequest $qreq) {
        assert(!$conf->external_login() && $conf->allow_user_self_register());
        assert($qreq->valid_post());

        self::clean_email($qreq);
        $info = self::user_lookup($conf, $qreq);
        if (!$info["ok"]) {
            return $info;
        }
        $user = $info["user"];

        $cdbu = $user->cdb_user();
        if (($cdbu && $cdbu->is_deleted())
            || $user->is_deleted()) {
            return [
                "ok" => false, "email" => true, "deleted" => true,
                "create_account" => true
            ];
        } else if ($cdbu && !$cdbu->password_unset()) {
            return [
                "ok" => false, "email" => true, "userexists" => true,
                "can_reset" => $cdbu->can_reset_password(),
                "contactdb" => true
            ];
        } else if (!$user->password_unset()) {
            return [
                "ok" => false, "email" => true, "userexists" => true,
                "can_reset" => $user->can_reset_password()
            ];
        } else if (!validate_email($qreq->email)) {
            return ["ok" => false, "email" => true, "invalidemail" => true];
        } else if (!$user->has_account_here() && !$user->store()) {
            return ["ok" => false, "email" => true, "internal" => true];
        }
        $conf->invalidate_user($user);
        $info = self::forgot_password_info($conf, $qreq, true);
        if ($info["ok"] && $info["mailtemplate"] === "@resetpassword") {
            $info["mailtemplate"] = "@newaccount.selfregister";
            if (self::check_setup_phase($info["user"])) {
                $info["firstuser"] = true;
            }
        }
        return $info;
    }


    /** @return array{ok:true,user:Contact,mailtemplate:string}|array{ok:false} */
    static function forgot_password_info(Conf $conf, Qrequest $qreq, $create) {
        if ($conf->external_login()) {
            return ["ok" => false, "noreset" => true];
        }

        // take nothing but the email from the request
        self::clean_email($qreq);
        $info = self::user_lookup($conf, $qreq, ["email"]);
        if (!$info["ok"]) {
            return $info;
        }
        $user = $info["user"];
        $cdbu = $user->cdb_user();

        // check for nonexistent users (placeholders count as nonexistent)
        if ((!$user->has_account_here() || $user->is_placeholder())
            && (!$cdbu || $cdbu->is_placeholder())
            && !$create) {
            return ["ok" => false, "email" => true, "unset" => true];
        }

        // check for users that cannot reset their password
        if (!$user->can_reset_password()) {
            if ($user->security_locked()) {
                $key = "noreset";
            } else if ($user->is_deleted()) {
                $key = "deleted";
            } else {
                $key = "nologin";
            }
            return ["ok" => false, "email" => true, $key => true];
        }

        // disabled users get mail saying they're disabled
        if ($user->is_disabled()
            || ($cdbu && $cdbu->is_disabled())
            || ((!$user->contactId || $user->is_placeholder())
                && !$user->allow_self_register())) {
            $template = "@resetdisabled";
        } else {
            $template = "@resetpassword";
        }
        return ["ok" => true, "user" => $user, "mailtemplate" => $template];
    }


    /** Return an error message if `$input` can't be a new password.
     * @param string $input
     * @return ?string */
    static function new_password_problem($input) {
        if (trim($input) !== $input) {
            return "<0>Passwords cannot begin or end with spaces";
        } else if (!is_valid_utf8($input)) {
            return "<0>Invalid UTF-8 in password";
        } else if (UnicodeHelper::utf8_glyphlen($input) <= 5) {
            return "<0>Password too short";
        } else if (strlen($input) > 72) {
            return "<0>Password too long";
        } else if (!Contact::valid_password($input)) {
            return "<0>Invalid password";
        }
        return null;
    }

    /** @param bool $explicit
     * @return Contact */
    static function logout(Contact $user, Qrequest $qreq, $explicit) {
        $qsess = $qreq->qsession();
        if ($qsess->maybe_open($user->conf)) {
            $qsess->clear();
            $qsess->commit();
        }
        if ($explicit) {
            if ($user->conf->login_type() === "htauth") {
                $qsess->open_new_sid();
                $qsess->set("reauth", true);
            } else {
                unlink_session();
            }
        }
        $user = Contact::make($user->conf);
        unset($qreq->actas, $qreq->cap, $qreq->forceShow, $qreq->override);
        return $user->activate($qreq, false);
    }


    /** @param ?string $email
     * @param array $info
     * @param ?MessageSet $ms
     * @return void */
    static function login_error(Conf $conf, $email, $info, $ms) {
        $email = trim($email ?? "");
        $problem = isset($info["invalid"]) ? "bad_password" : null;
        $e = "";
        $args = [];

        if (($info["ldap"] ?? false) && isset($info["ldap_detail"])) {
            $e = $info["ldap_detail"];
        } else if ($info["noemail"] ?? false) {
            $e = $conf->login_type() ? "<0>Enter your username" : "<0>Enter your email address";
        } else if ($info["invalidemail"] ?? false) {
            $e = "<0>Enter a valid email address";
        } else if ($info["noreset"] ?? false) {
            if ($info["email"] ?? false) {
                $e = "<0>User {email}’s password is locked and cannot be reset";
            } else {
                $e = "<0>Password reset links aren’t used for this site. Contact your system administrator if you’ve forgotten your password.";
            }
        } else if ($info["nologin"] ?? false) {
            if ($info["email"] ?? false) {
                $e = "<0>User {email} is not allowed to sign in to this site";
            } else {
                $e = "<0>Direct signin is not allowed on this site";
                $problem = "no_signin";
            }
        } else if ($info["noaccount"] ?? false) {
            $e = "<0>Account {email} not found";
            $problem = "no_account";
            if (!$conf->login_type()
                && $conf->allow_user_self_register()
                && $email !== ""
                && !($info["deleted"] ?? false)) {
                $args[] = new FmtArg("newaccount", $conf->hoturl("newaccount", ["email" => $email]));
            }
        } else if ($info["unset"] ?? false) {
            $e = "<0>User {email} has not set a password";
            $problem = "no_password";
        } else if ($info["userexists"] ?? false) {
            $e = "<0>Account {email} already exists";
            $problem = "account_exists";
        } else if ($info["deleted"] ?? false) {
            $e = "account_deleted";
        } else if ($info["disabled"] ?? false) {
            $e = "account_disabled";
        } else if ($info["reset"] ?? false) {
            $e = "<0>Password expired";
            $problem = "password_expired";
        } else if ($info["nopw"] ?? false) {
            $e = "<0>Enter your password";
        } else if ($info["nopost"] ?? false) {
            $e = "<0>Automatic login links have been disabled for security. Use this form to sign in";
        } else if ($info["internal"] ?? false) {
            $e = "<0>Internal error";
        } else {
            $e = "<0>Password incorrect";
        }

        if ($email !== "") {
            $args[] = new FmtArg("email", $email, 0);
            $args[] = new FmtArg("signin", $conf->hoturl("signin", ["email" => $email]), 0);
            // offer password reset only if the site can send reset links
            if (($info["can_reset"] ?? false)
                && $conf->safe_baseurl() !== null) {
                $args[] = new FmtArg("forgotpassword", $conf->hoturl("forgotpassword", ["email" => $email]), 0);
            }
        }
        if ($problem) {
            $args[] = new FmtArg("problem", $problem);
        }
        if ($info["allow_redirect"] ?? false) {
            $args[] = new FmtArg("allow_redirect", true);
        }
        if ($info["create_account"] ?? false) {
            $args[] = new FmtArg("create_account", true);
        }
        $args[] = new FmtArg("expanded", true);

        $msg = $conf->_($e, ...$args);

        if (($info["allow_redirect"] ?? false)
            && $problem !== "bad_password"
            && ($urlarg = Fmt::find_arg($args, "forgotpassword"))
            && Qrequest::$main_request) {
            $conf->error_msg($msg);
            Qrequest::$main_request->redirect($urlarg->value);
        }

        if (!$ms) {
            $conf->error_msg($msg);
        } else if (isset($info["field"])) {
            $ms->error_at($info["field"], $msg);
        } else if (!isset($info["email"])) {
            $ms->error_at("password", $msg);
        } else {
            $ms->error_at("email", $msg);
            if (isset($info["password"])) {
                $ms->error_at("password");
            }
        }
    }
}
