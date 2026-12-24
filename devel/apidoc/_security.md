# securityScheme apiToken

External applications should authenticate to HotCRP’s API using bearer tokens.
Users can create tokens via Account settings > Developer; tokens can have
limited scope (e.g., read-only rights, or rights only for a subset of papers).
API requests supply a token with the `Authorization` header: `Authorization:
bearer TOKENNAME`.


# securityScheme session

Browser sessions authenticate to HotCRP’s API via a cookie. The name of the
cookie varies by installation. Operations other than GET and HEAD also require
a `post` query parameter for CSRF protection.


# securityScheme oauth2

HotCRP acts as an OAuth 2.0 and OpenID Connect provider for registered client
applications. A conference’s authorization endpoint is `/authorize` and its
token endpoint is `/api/oauthtoken`; discover them, and the scopes the
conference actually offers, from `/.well-known/oauth-authorization-server`.
Personal OAuth tokens can also be obtained under Account settings > Developer.

Every access token carries a **scope** that bounds its privileges. A request is
refused unless the token’s user can perform the request and the token’s scope
grants all permissions required for the request.

Scopes are written as a space-separated list of permissions. Many permissions
have the form `FAMILY:LEVEL`, as in `submeta:read` or `comment:admin`. There
are three hierarchical levels, `read`, `write`, and `admin`. `read` grants read
access. `write` adds support for ordinary writes: editing submissions, reviews,
comments, tags, and preferences as the normal process allows. `admin` completes
the permissions with support for dangerous or unusual writes, such as writes
that are hard or impossible to undo (withdrawing or deleting a submission),
writes that control access to a submission (share links, review tokens, and
review requests—but note that modifying a submission’s authors or contacts only
requires `write` level), and writes outside the normal process (changing other
users’ reviews, comments, twiddle tags, or named searches; changing a
submission’s track or submission class; acting after a deadline; and changing
site settings).

The general permissions `read`, `write`, and `admin` grant that level across
every family, `all` grants everything, and `none` grants no API access at all.

A permission may be narrowed to a subset of submissions by appending a selector:
`#12` limits it to submission 12, `#tag` to the submissions carrying that tag,
and `?q=SEARCH` to the submissions matching a search. For example,
`paper:write#discuss` permits writing only to submissions tagged `#discuss`.

Scopes never grant administrative *authority*: an unprivileged author’s
`admin`-scoped token still can’t administer the site, and a chair’s tokens are
still limited by that chair’s rights.

* scope openid: Authenticate the user and issue an ID token. Grants no API
  access on its own.
* scope email: Include the user’s email address in the ID token and `userinfo`.
  Grants no API access on its own.
* scope profile: Include the user’s name and other profile claims in the ID
  token and `userinfo`. Grants no API access on its own.

* scope submeta:read: Read submission metadata: fields, authors, topics,
  decisions, and status. Does not grant access to document contents.
* scope submeta:write: Read and modify submission metadata.
* scope submeta:admin: Also allows withdrawing submissions; managing share
  links; and administering submissions, including editing them after deadlines
  and changing their decisions, conflicts, leads, shepherds, and
  administrators.

* scope document:read: Read documents — submission PDFs and attachments — and
  the submission metadata needed to locate them.
* scope document:write: Read and upload documents, and modify the submissions
  they belong to.

* scope submission:read: Read submissions and their documents.
* scope submission:write: Read and modify submissions and their documents.
* scope submission:admin: Also allows everything `submeta:admin` allows.

* scope review:read: Read reviews.
* scope review:write: Read and write reviews, including submitting the caller’s
  own.
* scope review:admin: Also allows editing other users’ reviews; assigning,
  requesting, approving, unsubmitting, and deleting reviews; changing review
  rounds; overriding review deadlines; and obtaining review tokens.

* scope tag:read: Read submission tags.
* scope tag:write: Read and change the submission tags the caller can see,
  except read-only tags and twiddle tags belonging to other users.
* scope tag:admin: Also allows changing read-only tags (including track and
  submission class tags), other users’ twiddle tags, tags on submissions the PC
  cannot yet see, and site-wide tags on submissions the caller is conflicted
  with.

* scope comment:read: Read comments and responses.
* scope comment:write: Read and write comments and responses.
* scope comment:admin: Also allows editing other users’ comments, frozen
  comments, and responses outside the response period.

* scope preference:read: Read review preferences.
* scope preference:write: Read and set review preferences.
* scope preference:admin: Also allows setting other PC members’ preferences.

* scope reaction:read: Read review ratings and other reactions.
* scope reaction:write: Read and record the caller’s own review ratings and
  other reactions.
* scope reaction:admin: Also allows clearing all ratings on a review.

* scope paper:read: Read submissions, documents, reviews, tags, comments,
  preferences, and reactions. Equivalent to `submission:read review:read
  tag:read comment:read preference:read reaction:read`.
* scope paper:write: Read and write submissions, documents, reviews, tags,
  comments, preferences, and reactions.
* scope paper:admin: Equivalent to `submission:admin review:admin tag:admin
  comment:admin preference:admin reaction:admin`. Also allows deleting
  submissions.

* scope user:read: Read users and accounts, such as the PC list.
* scope user:write: Read users, and modify the caller’s own account, such as
  accepting clickthrough agreements.
* scope user:admin: Also allows disabling and enabling accounts, sending
  account information, and the `disable_users` parameter.

* scope settings:read: Read site settings.
* scope settings:admin: Also allows modifying site settings, including adding
  topics with the `add_topics` parameter.

* scope other:read: Read everything not covered by another family: search
  metadata, the meeting tracker, notifications, and session state.
* scope other:write: Read and modify everything not covered by another family.
* scope other:admin: Also allows changing other users’ named searches and
  formulas.

* scope actas: Act as other users with the `actas` parameter, which applies the
  token’s other scopes as that user. Requires site administrator privilege.
  Included only in `admin` and `all`.

* scope read: Read access across every family, including settings.
* scope write: Read and write access across every family. Does not include
  any `admin`-level permission.
* scope admin: Equivalent to `all`.
* scope all: Every permission, including `actas`.

* scope none: No API access. Useful with `openid` when an application only
  needs to identify the user.
