# Submissions

These endpoints query and modify HotCRP submissions. They deal with **submission
objects**, which are JSON representations of submissions.

Each submission object has an `object` field (set to the constant string
`"paper"`), a `pid` field, and a `status` field. Complete submission
objects also include every submission field, such as `title`,
`abstract`, `authors`, `topics`, and `pc_conflicts`. However, methods that
return submissions only fill in fields that exist and that the accessing user is
allowed to see.

Submission endpoints always return complete submission objects. To select
specific fields of submissions, or to return computed fields, use the
`/search` or `/searchaction` endpoints.

## Downloads

`download=1` returns the response as a file, and drops HotCRP’s JSON envelope
in favor of the bare payload that the matching `POST` accepts—so a client can
download a submission, edit it, and upload it again:

* [`paper`](#get-paper) with `download=1` returns one submission object, ready
  to `POST` to [`paper`](#post-paper).
* [`papers`](#get-papers) with `download=1` returns a bare array of submission
  objects, ready to `POST` to [`papers`](#post-papers).

The parameter means the same thing on the [review](#tag-reviews) endpoints.
Because a bare payload has no `message_list`, `download=1` discards search
diagnostics; errors still arrive in the usual envelope.


# get /{p}/paper

> Retrieve submission

Retrieve a submission object specified by `p`, a submission ID. The submission
object is returned in the `paper` response field. Error messages—for
instance, about permission errors or nonexistent submissions—are returned in
`message_list`.

* scope submeta:read
* param ?forceShow
* param ?word_limit =soft|hard: Which word limit applies to long text fields.
  `soft` (the default) returns each field cut at its word limit; `hard` returns
  the full text, cut only at the hard word limit (if any). Fields over a limit
  are named in the response’s `overlong` and `truncated` keys.

    * default soft
* param ?tags tags_mode: Which tags to include in the returned submission
  object: true includes all tags you can see, false omits tags, and `public`
  includes only public tags (no private, chair-only `~~`, or hidden tags).

    * default true
* param ?download boolean: True returns the bare submission object as a file
  (see [Downloads](#tag-submissions)) instead of the usual response envelope.
* response ?paper paper: The requested submission object.

    * condition !download
* badge featured


# post /paper

> Create or modify submission

Create or modify a submission specified by `p`, a submission ID.

Setting `p=new` will create a new submission; the response will contain the
chosen submission ID.

The modification is specified in JSON in any of these forms:

1. In a JSON-formatted request parameter named `json`.
2. As a JSON request body (when the request body has content-type
   `application/json`).
3. As a ZIP archive (when the request body has content-type
   `application/zip`). The archive must contain a file named `data.json`; it
   may contain other files too.
4. As a previously-uploaded JSON or ZIP file, represented by an [upload
   token](#post-upload) in the `upload` parameter.

The JSON object is a submission object whose fields define the modifications
applied to the submission. The object need not specify all submission fields;
absent fields remain unchanged.

The `p` request parameter is optional. If it is unset, HotCRP uses the `pid`
from the supplied JSON. If both the `p` parameter and the JSON `pid` field
are present, then they must match.

The API also supports form upload using the parameter conventions of the HotCRP
web application. These conventions are subject to change, and third-party
applications should prefer JSON.

The [`GET /paper`](#get-paper) endpoint defaults to truncating word-limited text
fields at their soft word limits. A field truncated this way (marked `soft`
under the uploaded JSON‘s `truncated` key) is not saved, and is reported as an
error. Provide `word_limit=hard` to `GET /paper` to avoid this error.

To test a modification without saving, supply a `dry_run=1` parameter. This
will test the uploaded JSON but make no visible changes to the database.
Supply `dry_run=if_warning` to save only if the modification produces no
warnings, or `dry_run=if_error` to save unless it produces an error (some
mistakes, such as missing required fields or fields with invalid values, are
reported as errors but do not ordinarily prevent saving). The response reports
`dry_run` when a save was withheld.


## ZIP and form uploads

A ZIP upload should contain a file named `data.json` (`PREFIX-data.json` is
also acceptable). This file’s content is parsed as JSON. Submission fields in
the JSON can refer to other files in the ZIP. For instance, this shell session
uploads a new submission with content `paper.pdf`:

```
$ cat data.json
{
	"object": "paper",
	"pid": "new",
	"title": "Aught: A Methodology for the Visualization of Scheme",
	"authors": [{"name": "Nevaeh Gomez", "email": "ngomez@example.edu"}],
	"submission": {"content_file": "paper.pdf"},
	"status": "submitted"
}
$ zip upload.zip data.json paper.pdf
$ curl -H "Authorization: bearer hct_XXX" --data-binary @upload.zip -H "Content-Type: application/zip" SITEURL/api/paper
```

This shell session does the same, but using `multipart/form-data`.

```
$ curl -H "Authorization: bearer hct_XXX" -F "json=<data.json" -F paper.pdf=@paper.pdf SITEURL/api/paper
```

> [!CAUTION]
> `multipart/form-data` uploads are processed by PHP, which mangles field names
> containing spaces, periods, and brackets (for instance, `paper.pdf` becomes
> `paper_pdf`). The example above works, but an upload may fail or have
> unexpected results if mangled names collide.

## Administrator use

Submission administrators can use this endpoint to set some submission fields,
such as `decision`, that have other endpoints as well.

Users who can change a submission’s tags can change them here too. `tags`
adds and changes tags, and removes tags prefixed with `-`, leaving other tags
alone; `add_tags` and `remove_tags` add and remove tags. Each is a list of
tags or a space-separated string. Set `reset_tags` to `true` to first remove
all tags the user can change (tags they cannot change are left alone), or
include `-all` in `tags` to remove them at that point in the list; for
instance, `{"reset_tags": true, "tags": ["a", "b"]}` replaces the user’s
tags with `a` and `b`. Tags are changed after the submission is saved, so tag
problems are reported as warnings. Tag changes from users who cannot change
the submission’s tags are ignored with a warning. The `tags` parameter can
limit tag changes to public tags, or ignore them entirely. Tag changes appear
in the change list as `tags` (including for dry runs), but are not reported to
authors.

A submission’s class is a tag, so the same users can change it by setting
`submission_class` (or `sclass`) to a submission class tag, or to `unnamed`
for the default class. The class is applied after other tag changes, so it
takes precedence over them.

Site administrators can choose specific IDs for new submissions by setting `p`
(or JSON `pid`) to the chosen ID. Such a request will either modify an existing
submission or create a new submission with that ID. To avoid overwriting an
existing submission, set the submission JSON’s `if_unmodified_since` to
`0`.

* scope submeta:write
* scope submeta:admin - if editing a submission as an administrator
* body application/json paper: A submission object sent as a raw JSON body.

    * oneof body
* body application/zip: A ZIP archive containing `data.json` (and any files it references).

    * oneof body
* param ?=json string: A submission object supplied in a `json` request parameter.

    * oneof body
* param ?upload upload_token: An [upload token](#post-upload) for a previously-uploaded JSON or ZIP file.

    * oneof body
* param dry_run dry_run_mode: True checks input for errors, but does not save changes; `if_warning` saves only if there are no errors or warnings, `if_error` only if there are no errors
* param ?if_unmodified_since string: Reject the modification if the submission has
  been modified since this time (a Unix timestamp, or `0`). If set, a submission
  JSON’s `if_unmodified_since` takes precedence over this parameter.
* param ignore_unwritable_fields boolean: True ignores attempts to modify
  unwritable fields.
* param disable_users boolean: True disables any newly-created users.

    When an administrator creates submissions on behalf of other people, HotCRP
    normally creates accounts for any new contacts named in the input. Set
    `disable_users=1` to create those accounts as *disabled*: the new users cannot
    sign in or receive email until an administrator explicitly enables them. This
    is useful when importing submissions in bulk and you don’t yet want to notify
    the people involved. Placeholder accounts for people who have never signed
    in are also disabled when they become authors or contacts. Requires
    `user:admin` scope.

    * badge siteadmin
* param add_topics boolean: True automatically adds topics from input papers to
  the conference’s topics list.

    * badge siteadmin
* param reason string: Optional text included in notification emails
* param notify boolean: False disables all email notifications

    * default true
    * badge siteadmin
* param notify_authors boolean: False disables email notifications to authors

    * default true
    * badge admin
* param ?word_limit =soft|hard: Which word limit applies to long text fields
  in the returned submission object.

    * default hard
* param ?tags tags_mode: Which tags to change and return: true includes all
  tags, false ignores tag changes and omits tags from the returned submission
  object, and `public` changes and returns only public tags (no private,
  chair-only `~~`, or hidden tags). With `public`, `reset_tags` and `-all`
  remove only public tags. The submission class is changed regardless.

    * default true
* response ?dry_run boolean: True for `dry_run` requests.
* response ?pid pid: ID of the modified or newly created submission.
* response ?+valid boolean: True if and only if the modification was valid.

    For a non-dry-run request, `"valid": true` also means the database changes
    were committed.

* response ?+change_list [string]: Names of the fields the request attempted to modify.

    `change_list` reflects what the request *attempted* to change, so
    successful, failed, and dry-run requests can all return a nonempty list. If
    the submission is new, the `change_list` will begin with `"new"`.

* response ?conflict boolean: True when the modification was rejected by an
  `if_unmodified_since` edit-conflict check.
* response ?paper paper: The modified submission object.

    * condition valid
    * condition !dry_run

* badge featured


# delete /{p}/paper

> Delete submission

Delete the submission specified by `p`, a submission ID. Deleting a submission
deletes its reviews and comments too.

* scope paper:admin
* param ?if_unmodified_since string: Don’t delete if modified since this time
* param ?forceShow
* param ?dry_run dry_run_mode: True checks the request but does not delete; `if_warning` deletes only if there are no errors or warnings, `if_error` only if there are no errors
* param ?notify boolean: False disables all email notifications

    * default true
    * badge siteadmin
* param ?notify_authors boolean: False disables email notifications to authors

    * default true
* param ?reason string: Optional text included in notification emails
* response ?dry_run boolean: True for `dry_run` requests
* response valid boolean: True if the delete request was valid
* response change_list [string]: Always `["delete"]`.
* response ?conflict boolean: True when the delete was rejected by the
  `if_unmodified_since` edit-conflict check.
* response ?pid pid: The deleted submission’s ID.
* badge featured
* badge admin


# get /papers

> Retrieve multiple submissions

Retrieve submission objects matching a search.

The search is specified in the `q` parameter (and other search parameters,
such as `t` and `qt`). All matching visible submissions are returned, as an
array of submission objects, in the response field `papers`.

Since searches silently filter out non-viewable submissions, `/papers?q=1010`
and `/paper?p=1010` can return different error messages. The `/paper` request
might return an error like “Submission #1010 does not exist” or “You aren’t
allowed to view submission #1010”, whereas the `/papers` request will return
no errors. To obtain warnings for missing submissions that were explicitly
listed in a query, supply a `warn_missing=1` parameter.

* scope submeta:read
* param q search_string: The search expression.
* param t

    * default viewable
    * group Search modifiers
* param qt

    * group Search modifiers
* param sort

    * group Search modifiers
* param scoresort

    * group Search modifiers
* param reviewer

    * group Search modifiers
* param warn_missing boolean: Get warnings for missing submissions
* param ?word_limit =soft|hard: Which word limit applies to long text fields.

    * default soft
* param ?tags tags_mode: Which tags to include in the returned submission
  objects: true includes all tags you can see, false omits tags, and `public`
  includes only public tags (no private, chair-only `~~`, or hidden tags).

    * default true
* param ?download boolean: True returns a bare array of submission objects as a
  file (see [Downloads](#tag-submissions)) instead of the usual response envelope.
* response ?papers [paper]: The matching submission objects.

    * condition !download
* badge featured


# post /papers

> Create or modify multiple submissions

Create or modify multiple submissions.

This administrator-only endpoint modifies multiple submissions at once. Its
request formats are similar to that of `POST /{p}/paper`: it can accept a
JSON, ZIP, or form-encoded request body with a `json` parameter, and ZIP and
form-encoded requests can also include attached files.

The JSON provided for `/papers` should be an *array* of JSON objects; each
object is applied independently. The per-submission results are returned in
the `status_list` response field (described below). The response
`message_list` contains all messages relating to the save; each message’s
`landmark` field is set to the integer index of the relevant submission in the
input array.

## Modify matching submissions

Alternatively, you can provide a `q` search query parameter and a *single*
JSON modification object lacking the `pid` field. The JSON modification will
be applied to all papers returned by the `q` search query.


* scope submeta:admin
* body application/json [paper]: An array of submission objects sent as a raw JSON body.

    * oneof body
* body application/zip: A ZIP archive containing `data.json` (and any files it references).

    * oneof body
* param ?=json string: Submission objects supplied in a `json` request parameter.

    * oneof body
* param ?upload upload_token: An [upload token](#post-upload) for a previously-uploaded JSON or ZIP file.

    * oneof body
* param dry_run dry_run_mode: True checks input for errors, but does not save changes; `if_warning` saves only if there are no errors or warnings, `if_error` only if there are no errors
* param ignore_unwritable_fields boolean: True ignores attempts to modify
  unwritable fields.
* param disable_users boolean: True disables any newly-created users. Requires
  `user:admin` scope.

    * badge siteadmin
* param add_topics boolean: True automatically adds topics from input papers

    * badge siteadmin
* param notify boolean: False disables all email notifications

    * default true
    * badge siteadmin
* param ?q search_string: Search query for match requests
* param t

    * default viewable
    * group Search modifiers
* param qt

    * group Search modifiers
* param sort

    * group Search modifiers
* param scoresort

    * group Search modifiers
* param reviewer

    * group Search modifiers
* param ?word_limit =soft|hard: Which word limit applies to long text fields
  in the returned submission objects.

    * default hard
* param ?tags tags_mode: Which tags to change and return: true includes all
  tags, false ignores tag changes and omits tags from the returned submission
  objects, and `public` changes and returns only public tags (no private,
  chair-only `~~`, or hidden tags). With `public`, `reset_tags` and `-all`
  remove only public tags. The submission class is changed regardless.

    * default true
* response ?papers [paper]: The modified submission objects.

    * condition !dry_run
* response ?+status_list [update_status]: Per-submission results, one entry per input object.

    For array input, `status_list` has the same length and order as the input:
    entry *i* reports the `valid` flag, `change_list`, `pid`, and (for an
    edit-conflict rejection) `conflict` of update *i*.

* badge featured
* badge siteadmin


# get /potentialconflicts

> Compute potential PC conflicts

Return the program-committee members who potentially conflict with a
submission—either because they are an author of it, or because their name,
affiliation, or collaborators overlap with the submission’s. Authors use this
while preparing a submission to see who is conflicted; administrators use it to
audit declared conflicts. It is available to a submission’s authors and to
administrators, and only when the submission’s PC-conflicts field is present and
visible to the caller.

Identify the submission with `p`, or pass `p=new` (with an optional `sclass`) to
analyze a not-yet-created submission.

By default conflicts are computed from the submission’s saved authors and
collaborators. To preview conflicts for *unsaved* data—as the submission form
does while an author edits—supply prospective values instead, in one of two
ways:

* a `json` object with `authors` and/or `collaborators` members; or
* submission-form fields: `collaborators` text, and author entries as
  `authors:<n>:<field>` together with `has_authors=1`.

Each entry in `potential_conflicts` carries the conflicting PC member’s `uid` and
`email` and a `type`: `author` when they author the submission, or
`potentialconflict` for a name/affiliation/collaborator match. A
`potentialconflict` entry also includes a `description` (plain-text explanation)
and a `tooltip` (HTML).

* scope submeta:read
* param ?p pid: Submission to analyze; use `new` for an unsaved submission.
* param ?sclass string: Submission class, used when `p=new`.
* param ?json string: JSON object of prospective `authors` and/or `collaborators` to apply to the submission before analysis.

    * oneof unsaved
* param ?collaborators string: Prospective collaborators text (a form-field alternative to `json`).

    * oneof unsaved params
* param ?:authors string: Prospective author fields, `authors:<n>:<field>` (a form-field alternative to `json`).

    * oneof unsaved params
* param ?has_authors boolean: Set when supplying `authors:<n>:<field>` fields.

    * oneof unsaved params
* response potential_conflicts [potential_conflict]: The potentially-conflicted PC members.


# get /{p}/share

> Retrieve share link

Retrieve the share link for a submission. This link can be accessed by users not
signed in to HotCRP; it grants view-only access to the submission and its
documents. Only authors and submission administrators can fetch the share link.

* scope submeta:admin document:read review:read comment:read
* response ?url: The share link
* response ?token author_view_token: Token for this share link
* response ?token_type string: `"author_view"`
* response ?expires_at integer


# post /{p}/share

> Create, modify, or remove share link

Change the share link for a submission. The `share` parameter determines
whether a link should be created; it must be one of:

`no`
: Delete the current share link, if any.

`yes`
: Update a share link or create one if necessary. The expiration time of a
  current share link may be extended if `expires_in` requests it.

`reset`
: Reset the expiration time of an existing share link, if one exists.

`new`
: Delete any existing share link and create a new one.

Only authors and submission administrators can modify a share link.

* scope submeta:admin document:read review:read comment:read
* param !share share_action
* param ?expires_in integer
* response !token ?author_view_token
* response ?token_type string
* response ?expires_at integer
* response ?url


# delete /{p}/share

> Remove share link

Delete the share link for a submission, if any has been created.

* scope submeta:admin document:read review:read comment:read
* response !token null