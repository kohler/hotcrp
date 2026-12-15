<?php
// pages/p_oauth.php -- HotCRP OAuth 2 authentication page
// Copyright (c) 2022-2026 Eddie Kohler; see LICENSE.

namespace HotCRP;
use Conf, Contact, MessageItem, Navigation, NavigationState, Qrequest;
use Redirection, LoginHelper, TokenInfo, UpdateSession, UserSecurityEvent, UserStatus;
use Session_API;

class OAuth_Page {
    /** @var Conf */
    public $conf;
    /** @var Contact */
    public $viewer;
    /** @var Qrequest */
    public $qreq;
    /** @var ?string */
    public $site_uri;
    /** @var ?string */
    public $smsg;
    /** @var ?string */
    public $email;
    /** @var ?string */
    public $success_redirect;
    /** @var ?string */
    public $failure_redirect;
    /** @var bool */
    public $success = false;

    /** Testing hook: if set, called instead of an actual token request.
     * @var ?callable(OAuthProvider,array<string,string>):(array{int,string}) */
    static public $fetch_function;

    const SIGNIN_LIFETIME = 900;

    function __construct(Contact $viewer, Qrequest $qreq) {
        $this->conf = $viewer->conf;
        $this->viewer = $viewer;
        $this->qreq = $qreq;
        $this->site_uri = $qreq->navigation()->base_absolute();
    }

    /** @return MessageItem|list<MessageItem> */
    function start() {
        $this->qreq->open_session();
        $authi = OAuthProvider::find($this->conf, $this->qreq->authtype);
        if (!$authi) {
            if ($this->qreq->authtype) {
                return MessageItem::error("<0>{$this->qreq->authtype} authentication is not supported on this site");
            } else {
                return MessageItem::error("<0>OAuth authentication is not supported on this site");
            }
        }
        $reauth = friendly_boolean($this->qreq->reauth)
            && $this->viewer->has_email();

        $random_bytes = random_bytes(12 + 6 + ($authi->pkce ? 32 : 0));
        $nonce_bytes = substr($random_bytes, 0, 12);
        $smsg = base48_encode(substr($random_bytes, 12, 6));
        $pkce_bytes = substr($random_bytes, 12 + 6);

        $site_uri = $this->conf->baseurl();
        $tokdata = [
            "authtype" => $authi->name,
            "session" => $this->qreq->qsid(),
            "site_uri" => $site_uri,
            "nonce" => base48_encode($nonce_bytes),
            "smsg" => $smsg
        ];
        // `site_trusted`: `site_uri` is the configured site URL
        if (($safe_uri = $this->conf->safe_baseurl()) !== null
            && self::normalize_site_uri($safe_uri) === self::normalize_site_uri($site_uri)) {
            $tokdata["site_trusted"] = true;
        }
        if ($reauth) {
            $tokdata["reauth"] = $this->viewer->email;
            // Fix the freshness window here rather than reading it back off
            // the return leg: the request that starts a reauthentication must
            // not be able to widen it. `AuthenticationChecker` asks for 3600
            // at most.
            $ma = ctype_digit($this->qreq->max_age ?? "") ? intval($this->qreq->max_age) : 0;
            $tokdata["max_age"] = min($ma, 3600);
        } else if (ctype_digit($this->qreq->max_age ?? "")) {
            // a sign-in that must be fresh (e.g. for `prompt=login`)
            $tokdata["max_age"] = min(intval($this->qreq->max_age), 3600);
        }
        if (friendly_boolean($this->qreq->quiet)) {
            $tokdata["quiet"] = true;
        }
        if (($r = $this->qreq->success_redirect ?? $this->qreq->redirect) !== null) {
            $tokdata["success_redirect"] = $r;
        }
        if (($r = $this->qreq->failure_redirect ?? $this->qreq->redirect) !== null) {
            $tokdata["failure_redirect"] = $r;
        }
        if ($authi->pkce) {
            // the verifier stays here; only its hash goes to the provider
            $tokdata["code_verifier"] = base64url_encode($pkce_bytes);
        }

        $tok = new TokenInfo($this->conf, TokenInfo::OAUTHSIGNIN);
        $tok->set_contactdb(!!$this->conf->contactdb())
            ->set_expires_in(self::SIGNIN_LIFETIME)
            ->set_token_pattern("hcoa[20]")
            ->assign_data($tokdata)
            ->insert();
        if (!$tok->stored()) {
            return MessageItem::error("<0>Authentication attempt failed");
        }
        // nonce cookie will be consumed by the site that processes the response
        $this->qreq->set_cookie_opt("hotcrp-oauth-nonce-" . $tokdata["nonce"], "1", [
            "expires" => Conf::$now + self::SIGNIN_LIFETIME, "httponly" => true,
            "path" => self::nonce_cookie_path($authi, $tokdata)
        ]);
        // smsg cookie will be consumed by our instance
        $this->qreq->set_cookie_opt("hotcrp-smsg-" . $smsg, Conf::smsg_cookie_value(), [
            "expires" => Conf::$now + self::SIGNIN_LIFETIME + 60, "httponly" => true
        ]);
        $params = "client_id=" . urlencode($authi->client_id)
            . "&response_type=code"
            . "&scope=" . rawurlencode($authi->scope ?? "openid email profile")
            . "&redirect_uri=" . rawurlencode($authi->redirect_uri)
            . "&state=" . $tok->salt
            . "&nonce=" . $tokdata["nonce"];
        if (isset($tokdata["code_verifier"])) {
            $params .= "&code_challenge=" . base64url_encode(hash("sha256", $tokdata["code_verifier"], true))
                . "&code_challenge_method=S256";
        }
        if ($reauth) {
            // `prompt=login` asks the provider to authenticate the user again;
            // `max_age` makes it say when it did, in `auth_time`, which is what
            // `instance_reauth` can actually check
            $params .= "&prompt=login&max_age=" . ($tokdata["max_age"] ?? 0)
                . "&login_hint=" . rawurlencode($this->viewer->email);
        } else {
            if (isset($this->qreq->email) && validate_email($this->qreq->email)) {
                $params .= "&login_hint=" . rawurlencode($this->qreq->email);
            }
            if (isset($tokdata["max_age"])) {
                $params .= ($tokdata["max_age"] === 0 ? "&prompt=login" : "")
                    . "&max_age=" . $tokdata["max_age"];
            }
        }
        $params .= "&claims=" . rawurlencode('{"id_token":{"auth_time":{"essential":true}}}');
        throw new Redirection(hoturl_add_raw($authi->auth_uri, $params));
    }

    /** Return the path scope for a sign-in request’s nonce cookie: the
     * directory of the site that will process the response. That is the
     * requesting site if the response can be forwarded there (`site_trusted`),
     * and otherwise the site named by `redirect_uri`.
     * @param OAuthProvider $authi
     * @param array<string,mixed> $tokdata
     * @return string */
    static function nonce_cookie_path($authi, $tokdata) {
        if ($tokdata["site_trusted"] ?? false) {
            $path = parse_url($tokdata["site_uri"], PHP_URL_PATH);
            if (!is_string($path) || $path === "") {
                return "/";
            }
            return str_ends_with($path, "/") ? $path : "{$path}/";
        }
        $path = parse_url($authi->redirect_uri, PHP_URL_PATH);
        $slash = is_string($path) ? strrpos($path, "/") : false;
        return $slash === false ? "/" : substr($path, 0, $slash + 1);
    }

    /** @param string $u
     * @return string */
    static private function normalize_site_uri($u) {
        $u = str_ends_with($u, "/") ? $u : "{$u}/";
        if (preg_match('/\A([a-z][-+.a-z0-9]*:\/\/[^\/]*)(.*)\z/is', $u, $m)) {
            $u = strtolower($m[1]) . $m[2];
        }
        return $u;
    }

    /** Parameters of a provider’s authorization response that are forwarded
     * to the site that made the request. */
    const FORWARD_PARAMS = ["code", "state", "error", "error_description", "error_uri", "iss"];

    /** If this authorization response answers a sign-in request made by a
     * different site, redirect it, unprocessed, to that site’s `oauth` page.
     * This lets several sites share one `redirect_uri` registered with the
     * provider: each request is then handled by the site that made it, with
     * that site’s accounts and session. The sites must share a contact
     * database, where sign-in requests are stored. The destination comes
     * from the stored request, never from this request, and must be a
     * configured site URL (`site_trusted`).
     * @return ?string */
    function forward_response() {
        if (isset($this->qreq->forwarded)
            || !is_string($this->qreq->state)) {
            // a forwarded response is handled here, even if this site’s URL
            // looks different from the one the request recorded
            return null;
        }
        $tok = TokenInfo::find_from($this->qreq->state, $this->conf, !!$this->conf->contactdb());
        if (!$tok
            || !$tok->is_active()
            || $tok->capabilityType !== TokenInfo::OAUTHSIGNIN
            || $tok->data("site_trusted") !== true
            || !is_string(($site_uri = $tok->data("site_uri")))
            || !preg_match('/\Ahttps?:\/\//i', $site_uri)
            || self::normalize_site_uri($site_uri) === self::normalize_site_uri($this->conf->baseurl())) {
            return null;
        }
        $param = [];
        foreach (self::FORWARD_PARAMS as $k) {
            if (is_string($this->qreq->$k)) {
                $param[$k] = $this->qreq->$k;
            }
        }
        $param["forwarded"] = "1";
        return self::normalize_site_uri($site_uri) . "oauth?" . http_build_query($param, "", "&", PHP_QUERY_RFC3986);
    }

    /** @return MessageItem|list<MessageItem> */
    function response() {
        $state = $this->qreq->state;
        if (!isset($state)) {
            return MessageItem::error("<0>OAuth authentication response parameters required");
        }
        $tok = TokenInfo::find_from($state, $this->conf, !!$this->conf->contactdb());
        if (!$tok) {
            return MessageItem::error("<0>Authentication request not found or expired");
        } else if (!$tok->is_active()) {
            return MessageItem::error("<0>Authentication request expired");
        } else if ($tok->capabilityType !== TokenInfo::OAUTHSIGNIN
                   || !$tok->data()) {
            return MessageItem::error("<0>Invalid authentication request ‘{$state}’, internal error");
        } else if (!$tok->consume()) {
            // claimed atomically: two callbacks arriving together must not both
            // proceed, which a `timeUsed` test cannot prevent
            return MessageItem::error("<0>Authentication request reused");
        }

        try {
            return $this->response_for($tok, $state);
        } finally {
            // however this ended, the request is spent
            $tok->delete();
        }
    }

    /** @param TokenInfo $tok
     * @param string $state
     * @return null|MessageItem|list<MessageItem> */
    private function response_for($tok, $state) {
        // set redirection information from token (an untrusted site URL
        // must name this site)
        $site_uri = $tok->data("site_uri");
        if (is_string($site_uri)
            && ($tok->data("site_trusted") === true
                || (is_string($this->site_uri)
                    && self::normalize_site_uri($site_uri) === self::normalize_site_uri($this->site_uri)))) {
            $this->site_uri = $site_uri;
        }
        if (!str_ends_with($this->site_uri, "/")) {
            $this->site_uri .= "/";
        }
        $redirect = $tok->data("redirect") /* XXX obsolete */;
        $this->success_redirect = $tok->data("success_redirect") ?? $redirect;
        $this->failure_redirect = $tok->data("failure_redirect") ?? $redirect;
        $this->smsg = $tok->data("smsg");

        if (($nonce = $tok->data("nonce")) !== null) {
            $noncematch = isset($_COOKIE["hotcrp-oauth-nonce-{$nonce}"]);
            $this->qreq->set_httponly_cookie("hotcrp-oauth-nonce-{$nonce}", "", Conf::$now - 86400);
        } else {
            $noncematch = true;
        }

        if (($tok->data("session") ?? "<NO SESSION>") !== $this->qreq->qsid()) {
            return MessageItem::error("<0>Authentication request ‘{$state}’ was for a different session");
        } else if (!$noncematch) {
            return MessageItem::error("<0>Authentication request ‘{$state}’ may have been replayed");
        } else if (!isset($this->qreq->code)) {
            return MessageItem::error("<0>Authentication failed");
        } else if (($authi = OAuthProvider::find($this->conf, $tok->data("authtype")))) {
            return $this->instance_response($authi, $tok);
        }
        return MessageItem::error("<0>OAuth authentication internal error");
    }

    /** @param OAuthProvider $authi
     * @param TokenInfo $tok
     * @return MessageItem|list<MessageItem> */
    /** Post `$param` to `$authi`'s token endpoint.
     * @param OAuthProvider $authi
     * @param array<string,string> $param
     * @return array{int,string} status (0 if the request failed) and body */
    private function token_request($authi, $param) {
        if (self::$fetch_function) {
            return (self::$fetch_function)($authi, $param);
        }
        $curlh = curl_init();
        curl_setopt($curlh, CURLOPT_URL, $authi->token_uri);
        curl_setopt($curlh, CURLOPT_POST, true);
        curl_setopt($curlh, CURLOPT_HTTPHEADER, ["Content-Type: application/x-www-form-urlencoded"]);
        curl_setopt($curlh, CURLOPT_TIMEOUT, 15);
        curl_setopt($curlh, CURLOPT_POSTFIELDS, http_build_query($param, "", "&"));
        curl_setopt($curlh, CURLOPT_RETURNTRANSFER, true);
        $txt = curl_exec($curlh);
        $status = curl_errno($curlh) ? 0 : curl_getinfo($curlh, CURLINFO_RESPONSE_CODE);
        return [$status, is_string($txt) ? $txt : ""];
    }

    private function instance_response($authi, $tok) {
        // make authentication request
        $post = [
            "code" => $this->qreq->code,
            "client_id" => $authi->client_id,
            "client_secret" => $authi->client_secret,
            "redirect_uri" => $authi->redirect_uri,
            "grant_type" => "authorization_code"
        ];
        if (($cv = $tok->data("code_verifier")) !== null) {
            $post["code_verifier"] = $cv;
        }
        list($status, $txt) = $this->token_request($authi, $post);

        // check response
        $response = $txt ? json_decode($txt) : null;
        if (!$response
            || !is_object($response)
            || !is_string($response->id_token ?? null)) {
            if ($status < 200 || $status > 299) {
                return MessageItem::error("<0>{$authi->title()} authentication returned an error");
            } else {
                return MessageItem::error("<0>{$authi->title()} authentication returned an incorrectly formatted response");
            }
        }

        // parse returned JSON web token
        $jwt = new JWTParser;
        $authi->nonce = $tok->data("nonce");
        if (!($jid = $jwt->validate($response->id_token))
            || !$jwt->validate_id_token($jid, $authi)) {
            return MessageItem::error("<0>Invalid {$authi->title()} authentication response (code {$jwt->errcode})");
        }

        if (isset($authi->token_function)
            && Conf::xt_resolve_require($authi)
            && ($ml = call_user_func($authi->token_function, $this, $authi, $response, $jid))) {
            return $ml;
        }

        // check returned email
        // This claim becomes an account key, so normalize it as
        // `LoginHelper::user_lookup` does; `Contact::store` requires a trimmed
        // email, and one longer than the `email` column cannot be stored as
        // itself. External logins deliberately skip `validate_email`.
        if (isset($jid->email) && is_string($jid->email)) {
            $jid->email = simplify_whitespace($jid->email);
        }
        if (!isset($jid->email)
            || !is_string($jid->email)
            || $jid->email === ""
            || strlen($jid->email) > 120
            || strpos($jid->email, " ") !== false) {
            return [
                MessageItem::error("<0>The {$authi->title()} authenticator didn’t provide your email"),
                MessageItem::inform("<0>HotCRP requires your email to sign you in.")
            ];
        }
        // The email names the account, so it must be verified: the provider
        // must say so, unless it is configured as trusted regardless.
        $ev = $jid->email_verified ?? null;
        if ($ev !== true
            && $ev !== "true"
            && !$authi->allow_unverified_email) {
            $ml = [
                MessageItem::error("<0>The {$authi->title()} authenticator hasn’t verified your email"),
                MessageItem::inform("<0>HotCRP requires a verified email to sign you in.")
            ];
            if ($this->show_admin_notes($jid->email)) {
                $ml[] = MessageItem::inform("<5><em>Note for administrators:</em> The " . htmlspecialchars($authi->title()) . " authenticator did not report that this email is verified. If its email addresses are trustworthy as reported, set <code>allow_unverified_email</code> to <code>true</code> in its <code>\$Opt[\"oAuthProviders\"]</code> entry.");
            }
            return $ml;
        }
        $this->email = $jid->email;

        // handle reauthentication requests
        if ($tok->data("reauth")) {
            return $this->instance_reauth($authi, $tok, $jid);
        }
        return $this->instance_signin($authi, $tok, $jid);
    }

    /** Return true if a sign-in failure for `$email` should include notes
     * on configuring HotCRP: the site is still being set up, or `$email`
     * belongs to a site administrator here. (`$email` may not be verified,
     * so these notes must reveal nothing sensitive.)
     * @param string $email
     * @return bool */
    private function show_admin_notes($email) {
        if ($this->conf->setting("setupPhase")) {
            return true;
        }
        $u = $this->conf->user_by_email($email);
        return $u && $u->privChair && !$u->is_disabled();
    }

    /** @param OAuthProvider $authi
     * @param TokenInfo $tok
     * @param object $jid
     * @return null|MessageItem|list<MessageItem> */
    private function instance_reauth($authi, $tok, $jid) {
        $reauth = $tok->data("reauth");
        $use = UserSecurityEvent::make($reauth, UserSecurityEvent::TYPE_OAUTH)
            ->set_subtype($authi->name)
            ->set_reason(UserSecurityEvent::REASON_REAUTH);
        if (strcasecmp($this->email, $reauth) !== 0) {
            $use->set_success(false)->store($this->qreq);
            return [
                MessageItem::error("<0>The {$authi->title()} authenticator verified the wrong email"),
                MessageItem::inform("<0>You must provide reauthentication for {$reauth}.")
            ];
        }
        // A confirmation is best when the provider says it authenticated the
        // user just now, in `auth_time`. A provider that relied on its own
        // session instead vouches for the account right now.
        $max_age = $tok->data("max_age") ?? 0;
        $auth_time = $jid->auth_time ?? null;
        if (is_int($auth_time)
            && $auth_time >= Conf::$now - max($max_age, 300)) {
            $use->timestamp = min($auth_time, Conf::$now);
        } else if (($u = $this->conf->user_by_email($reauth)
                         ?? $this->conf->cdb_user_by_email($reauth))
                   && $u->can_use_password()) {
            $use->set_success(false)->store($this->qreq);
            return [
                MessageItem::error("<0>The {$authi->title()} authenticator did not confirm a recent sign-in"),
                MessageItem::inform("<0>Confirm your account with your password instead.")
            ];
        } else {
            $use->set_roundtrip_only(true);
        }
        $use->store($this->qreq);
        $this->success = true;
        return $tok->data("quiet") ? [] : [MessageItem::success("<0>Authentication confirmed")];
    }

    /** @param list<int|array{string,float|false}> &$roles
     * @param string|list<string> $rc
     * @param bool $remove */
    private function parse_role_changes(&$roles, $rc, $remove) {
        $rcx = is_string($rc) ? preg_split('/[\s,;]+/', $rc) : $rc;
        foreach ($rcx as $rcn) {
            if (!is_string($rcn) || $rcn === "") {
                continue;
            }
            if (preg_match('/\A(?:\+|-|–|—|−)/s', $rcn, $m)) {
                if ($remove) {
                    continue;
                }
                $action = $m[0] === "+";
                $rcn = substr($rcn, strlen($m[0]));
            } else {
                $action = !$remove;
            }
            if (!preg_match('/\A((?:|~|~~)' . TAG_REGEX_NOTWIDDLE . ')(|[#](?:-?\d+(?:\.\d*)?|-?\.\d+|clear|))\z/', $rcn, $m)) {
                continue;
            }
            if (strcasecmp($m[1], "pc") === 0) {
                $change = Contact::ROLE_PC;
            } else if (strcasecmp($m[1], "chair") === 0) {
                $change = Contact::ROLE_CHAIR;
            } else if (strcasecmp($m[1], "sysadmin") === 0
                       || strcasecmp($m[1], "admin") === 0) {
                $change = Contact::ROLE_ADMIN;
            } else if (UserStatus::check_pc_tag($m[1])) {
                $change = $m[1];
            } else {
                continue;
            }
            if (is_int($change)) {
                if ($m[2] !== "") {
                    continue;
                }
                $roles[] = $action ? $change : -$change;
            } else if (!$action || strcasecmp($m[2], "#clear") === 0) {
                $roles[] = [$m[1], false];
            } else {
                $roles[] = [$m[1], $m[2] === "" ? 0 : (float) substr($m[2], 1)];
            }
        }
    }

    /** @param Contact $u
     * @param list<int|array{string,float|false}> $roles */
    private function apply_role_changes(Contact $u, $roles) {
        foreach ($roles as $r) {
            if (is_int($r)) {
                $u->set_prop("roles", $r < 0 ? $u->roles & ~(-$r) : $u->roles | $r);
            } else {
                $u->change_tag_prop($r[0], $r[1]);
            }
        }
        if (($u->roles & Contact::ROLE_CHAIR) !== 0) {
            $u->set_prop("roles", $u->roles | Contact::ROLE_PC);
        }
    }

    /** @param OAuthProvider $authi
     * @param TokenInfo $tok
     * @param object $jid
     * @return null|MessageItem|list<MessageItem> */
    private function instance_signin($authi, $tok, $jid) {
        $reg = ["email" => $jid->email];
        if (isset($jid->given_name) && is_string($jid->given_name)) {
            $reg["firstName"] = $jid->given_name;
        }
        if (isset($jid->family_name) && is_string($jid->family_name)) {
            $reg["lastName"] = $jid->family_name;
        }
        if (isset($jid->name) && is_string($jid->name)) {
            $reg["name"] = $jid->name;
        }
        if (isset($jid->orcid) && is_string($jid->orcid)) {
            $reg["orcid"] = $jid->orcid;
        }
        if (isset($jid->affiliation) && is_string($jid->affiliation)) {
            $reg["affiliation"] = $jid->affiliation;
        }

        $role_changes = [];
        if ($authi->roles || $authi->group_roles) {
            if ($authi->reset_roles) {
                $rc = $authi->reset_roles === true ? "pc admin chair" : $authi->reset_roles;
                $this->parse_role_changes($role_changes, $rc, true);
            }
            if ($authi->roles && isset($jid->roles) && is_array($jid->roles)) {
                $this->parse_role_changes($role_changes, $jid->roles, false);
            }
            if ($authi->group_roles && isset($jid->groups) && is_array($jid->groups)) {
                foreach ($authi->group_roles as $group => $rc) {
                    if (in_array($group, $jid->groups, true))
                        $this->parse_role_changes($role_changes, $rc, false);
                }
            }
        }

        $regu = Contact::make_keyed($this->conf, $reg);
        $this->apply_role_changes($regu, $role_changes);

        $info = LoginHelper::check_external_login($regu);
        if (!$info["ok"]) {
            LoginHelper::login_error($this->conf, $jid->email, $info, null);
            UserSecurityEvent::make($jid->email, UserSecurityEvent::TYPE_OAUTH)
                ->set_subtype($authi->name)
                ->set_success(false)
                ->store($this->qreq);
            return null;
        }

        $user = $info["user"];
        if (!empty($role_changes)) {
            $this->apply_role_changes($user, $role_changes);
            $user->save_roles($user->roles, $this->conf->root_user());
            $user->save_prop();
        }
        $firstuser = LoginHelper::check_setup_phase($user);

        $qs = $this->qreq->qsession();
        $qs->open_new_sid();  // prevent session fixation
        $xuser = $user->contactId ? $user : $user->cdb_user() ?? $user;
        $xuser->mark_login();
        $ui = UserSecurityEvent::session_user_add($qs, $user->email);
        UpdateSession::apply_theme($qs, $ui, $xuser->theme());
        $use = UserSecurityEvent::make($user->email, UserSecurityEvent::TYPE_OAUTH)
            ->set_subtype($authi->name);
        if (is_int($jid->auth_time ?? null)) {
            $use->timestamp = min($jid->auth_time, Conf::$now);
        } else {
            $use->set_roundtrip_only(true);
        }
        $use->store($this->qreq);
        $this->success = true;
        if ($tok->data("quiet")) {
            return [];
        } else if ($firstuser) {
            return [MessageItem::success("<0>Signed in"), MessageItem::inform("<0>As the first user, you have been assigned system administrator privilege.")];
        }
        return [MessageItem::success("<0>Signed in")];
    }

    private function resolve($ml) {
        if ($ml) {
            $this->conf->feedback_msg($ml);
        }
        $uri = $this->site_uri;
        $qs = $this->qreq->qsession();
        if ($this->success
            && count(Contact::session_emails($qs)) > 1
            && ($uindex = Contact::session_index_by_email($qs, $this->email)) >= 0) {
            $uri .= "u/{$uindex}/";
        }
        $r = $this->success ? $this->success_redirect : $this->failure_redirect;
        if ($r) {
            $rnav = NavigationState::make_base($uri);
            $uri = $rnav->resolve_within($r, $this->site_uri) ?? $uri;
        }
        // direct the saved messages to the relevant conference
        if ($this->smsg !== null) {
            Session_API::store_smsg($this->qreq, $this->smsg, ...$this->conf->claim_saved_messages());
        } else {
            $this->conf->saved_messages_commit($this->qreq);
        }
        throw new Redirection($uri);
    }

    static function go(Contact $user, Qrequest $qreq) {
        $user->conf->emit_credential_page_headers();
        $oap = new OAuth_Page($user, $qreq);
        $redirect = false;
        if (isset($qreq->state)) {
            if (($fwd = $oap->forward_response())) {
                throw new Redirection($fwd);
            }
            $oap->resolve($oap->response());
        } else if ($qreq->qsid()) {
            $oap->resolve($oap->start());
        } else if ($qreq->setcookie) {
            Navigation::http_response_code(400);
            $user->conf->feedback_msg(MessageItem::error($user->conf->_i("session_failed_error")));
            $qreq->print_header("Authentication", "oauth", ["action_bar" => "", "body_class" => "body-error"]);
            $qreq->print_footer();
        } else {
            $qreq->open_session();
            $qreq->redirect_self(["setcookie" => 1]);
        }
    }
}
