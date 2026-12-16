# HotCRP sessions

HotCRP identifies signed-in users through **sessions** identified by HTTP
cookies and stored using PHP’s native session store. The `$Opt["sessionName"]`
option sets the name of the session cookie; it defaults to the conference’s
database name.

Multiple conferences can share a session, allowing single sign-in across
conferences. This requires that the conferences have the same `sessionName`
and `sessionDomain` (so that browsers share the session cookie across sites).
Authentication data, including which users are signed in to the session and
when they confirmed their accounts, is intentionally shared among those
conferences: signing in to any such conference will sign the user in to all of
them. Conferences sharing a session should therefore share authentication
configuration (e.g., `$Opt["loginType"]`, `$Opt["oAuthProviders"]`).


## Global session data

Global session data is relevant for all conferences attached to a session.

### Session version and expiration

* `v` (integer): Version

    The version of this session data. Currently 2.

* `expt` (integer): Expiration time

    UNIX timestamp at which this session data should expire.

* `deletedat` (integer): Deletion state

    Set when the session ID has been regenerated (e.g., at sign-in). Requests
    presenting the old ID are served from the old session for 30 seconds.

* `sn` (string): Session name

    The session name (cookie name) under which the session was opened. A
    request presenting the session ID under a different session name gets a
    new, empty session instead. Sessions opened under the `sessionUpgrade`
    name are accepted and rebound to the current name.

### Account information

* `u` (string): Account email

    The email address of some validated account for this session. If `u` is
    not set, then no accounts are validated for this session. Usually, but not
    always, `u` corresponds to the account with session index 0.

* `us` (list of strings): All account emails

    The email addresses of all validated accounts for this session. Multiple
    accounts can sign in to a single session using “Add account”. `us[0]` is
    the email address of the first account to log in, `us[1]` the second, and
    so forth. A URL like `https://conf.hotcrp.com/u/N/` accesses the given
    conference using account `N`. If `us` is not set but `u` is, then `us`
    defaults to the one-element list `[u]`. If an account is removed from an
    active session, but the session remains active, then that entry in `us`
    is set to an empty string.

* `uchoice` (associative array): Account choice

    When a user is signed in to multiple accounts, HotCRP tries to remember
    the most relevant account for each conference. On receiving a request for
    a plain conference URL (e.g., `https://conf.hotcrp.com/` rather than
    `https://conf.hotcrp.com/u/1/`), HotCRP looks up the best user for that
    conference using `uchoice` and redirects appropriately.

    `uchoice` is keyed by `@DBNAME`, where `DBNAME` is the name of a
    conference database. Each value is a two-element list `[USERINDEX,
    USETIME]`. `USERINDEX` is the most recent user index for this conference,
    and `USETIME` is the UNIX timestamp at which this mapping was used.
    Mappings in `uchoice` are garbage-collected after 60 days.

* `usec` (list of associative arrays): Account security events

    Security information about recent login attempts and security events on
    this session. Each element of the list has the following format:

    * `u` (optional integer, default 0): Index of the relevant account in the
      `us` list.
    * `e` (optional string): Email address of the relevant account. At most
      one of `u` and `e` will be present.
    * `t` (optional integer, default 0): Type of security check. 0 is for
      HotCRP passwords, 1 for OAuth providers, 2 for TOTP MFA requests.
    * `s` (optional string): For OAuth events, the name of the provider.
    * `r` (optional integer, default 0): Reason for the security event. 0 is
      used for login attempts, 1 for security confirmations (e.g., preceding
      attempts to change password), 2 for authorizations granted to OAuth
      clients. Reason 2 is not an authentication and never satisfies one.
    * `ci` (optional string): For reason 2, the `client_id` that was
      authorized.
    * `ru` (optional string): For reason 2, the `redirect_uri` the
      authorization was granted for.
    * `sc` (optional string): For reason 2, the scope that was granted.
    * `db` (optional string): For reason 2, the conference the authorization
      was granted at. Absent for a contact-database client, whose grant is
      cross-conference by design.
    * `rt` (optional boolean, default false): For OAuth events, true means
      the provider vouched for the account without saying when it
      authenticated the user, so `a` is only when the provider vouched. Such
      an event doesn't answer an OAuth client's request for a fresh sign-in.
    * `x` (optional boolean, default false): Error status. False means the
      check succeeded, true means it failed.
    * `a` (integer timestamp): Time of the event.

    A reason-2 event replaces any earlier one for the same account and
    `ci`, and at most 200 are kept in a session.

* `themes` (list of nullable strings): Array of theme by user index

### Other

* `addrs` (list of up to 5 strings): Recent IP addresses

    The 5 most recent IP addresses that have accessed this session data.

* `smsg` (list): Messages saved across API calls

* `sg` (string): Recent settings group

* `pg` (string): Recent profile group

* `login_bounce`


## Conference session data

Session data relevant to the conference with database name `DBNAME` is stored
in an associative array in the session with key `@DBNAME`.

* `rev_tokens`

* `pldisplay`

* `pfdisplay`

* `scoresort`

* `uldisplay`

* `msgs`

* `settings_highlight`

* `freshlogin`

* `profile_redirect`
