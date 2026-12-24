<?php
// paperstatus.php -- HotCRP helper for reading/storing papers as JSON
// Copyright (c) 2008-2026 Eddie Kohler; see LICENSE.

final class PaperStatus_StatusInfo {
    public $submitted;
    public $draft;
    public $withdrawn;
    public $final_submitted;
    public $submitted_at;
    public $withdrawn_at;
    public $final_submitted_at;
    public $modified_at;
    public $if_unmodified_since;
    public $withdraw_reason;
}

final class PaperStatus extends MessageSet {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $user;
    /** @var bool */
    private $ignore_errors = false;
    /** @var bool */
    private $ignore_unwritable_fields = true;
    /** @var bool|'public' */
    private $include_tags = true;
    /** @var bool */
    private $disable_users = false;
    /** @var bool
     * @readonly */
    public $notify = true;
    /** @var bool
     * @readonly */
    public $notify_authors = true;
    /** @var ?string */
    private $notify_reason;
    /** @var ?bool */
    private $override_json_fields;
    /** @var bool */
    private $json_fields;
    /** @var int */
    private $doc_savef = DocumentInfo::SAVEF_DELAY_PROP;
    /** @var list<callable> */
    private $_on_document_import = [];

    /** @var ?PaperInfo */
    private $prow;
    /** @var int */
    public $paperId;
    /** @var ?PaperInfo */
    private $saved_prow;
    /** @var ?string */
    public $title;
    /** @var ?list<PaperOption> */
    private $_submitted_problem_fields;
    /** @var ?list<string> */
    private $_unknown_fields;
    /** @var array<int,string> */
    private $_truncated_fields = [];
    /** @var list<PaperOption> */
    private $_fdiffs;
    /** @var list<PaperOption> */
    private $_reset_fields;
    /** @var list<string> */
    private $_xdiffs;
    /** @var ?list<PaperOption> */
    private $_resave_fields;
    /** @var int */
    private $_conflict_changemask;
    /** @var associative-array<int,array{int,int,int}> */
    private $_conflict_values;
    /** @var ?list<array{int,int,int}> */
    private $_conflict_ins;
    /** @var ?list<int> */
    private $_author_change_cids;
    /** @var ?list<Contact> */
    private $_created_contacts;
    /** @var bool */
    private $_paper_submitted;
    /** @var bool */
    private $_documents_changed;
    /** @var bool */
    private $_deadline_field_changed;
    /** @var bool */
    private $_exempt_field_changed;
    /** @var list<DocumentInfo> */
    private $_docs;
    /** @var ?DocumentImporter */
    private $_importer;
    /** @var list<array{string,float|false}> */
    private $_tags_changed;
    /** @var list<string> */
    private $_tag_assignments;
    /** @var list<'tags'|'submission_class'> */
    private $_tag_fields;
    /** @var int */
    private $_save_status;

    const SSF_PREPARED = 1;
    const SSF_SAVED = 2;
    const SSF_ABORTED = 4;
    const SSF_NEW = 8;
    const SSF_FINAL_PHASE = 16;
    const SSF_SUBMIT = 32;
    const SSF_NEWSUBMIT = 64;
    const SSF_FINALSUBMIT = 128;
    const SSF_ADMIN_UPDATE = 256;
    const SSF_PIDFAIL = 512;
    const SSF_WITHDRAWN = 1024;

    function __construct(Contact $user) {
        $this->conf = $user->conf;
        $this->user = $user;
        if ($user->privChair) {
            $this->doc_savef |= DocumentInfo::SAVEF_ALLOW_HASH_WITHOUT_CONTENT;
        }
        $this->set_message_formatter($this->conf);
    }

    /** @return PaperStatus */
    static function make_prow(Contact $user, PaperInfo $prow) {
        $ps = new PaperStatus($user);
        $ps->prow = $prow;
        return $ps;
    }

    /** @param bool $x
     * @return $this */
    function set_ignore_errors($x) {
        $this->ignore_errors = $x;
        return $this;
    }

    /** @param bool $x
     * @return $this */
    function set_ignore_unwritable_fields($x) {
        $this->ignore_unwritable_fields = $x;
        return $this;
    }

    /** Set which tag changes (`tags`, `add_tags`, and so forth) to apply:
     * all (true), none (false), or only changes to public tags (`public`; see
     * `TagMap::is_public`). Other tag changes are ignored. Submission classes
     * are saved regardless.
     * @param bool|'public' $x
     * @return $this */
    function set_include_tags($x) {
        $this->include_tags = $x;
        return $this;
    }

    /** @param bool $x
     * @return $this */
    function set_disable_users($x) {
        $this->disable_users = $x;
        return $this;
    }

    /** @param bool $x
     * @return $this
     * @suppress PhanAccessReadOnlyProperty */
    function set_notify($x) {
        $this->notify = $x;
        return $this;
    }

    /** @param bool $x
     * @return $this
     * @suppress PhanAccessReadOnlyProperty */
    function set_notify_authors($x) {
        $this->notify_authors = $x;
        return $this;
    }

    /** @param ?string $x
     * @return $this */
    function set_notify_reason($x) {
        $this->notify_reason = $x;
        return $this;
    }

    /** @param ?bool $x
     * @return $this */
    function set_json_fields($x) {
        $this->override_json_fields = $x;
        return $this;
    }

    /** @param int $f
     * @param bool $x
     * @return $this */
    private function set_doc_savef($f, $x) {
        $this->doc_savef = ($this->doc_savef & ~$f) | ($x ? $f : 0);
        return $this;
    }

    /** @param bool $x
     * @return $this */
    function set_any_content_file($x) {
        return $this->set_doc_savef(DocumentInfo::SAVEF_ANY_CONTENT_FILE, $x);
    }

    /** @param bool $x
     * @return $this */
    function set_trust_document_metadata($x) {
        return $this->set_doc_savef(DocumentInfo::SAVEF_TRUST_METADATA, $x);
    }

    /** @param callable(object,PaperOption,PaperStatus):(?bool) $cb
     * @return $this */
    function on_document_import($cb) {
        $this->_on_document_import[] = $cb;
        return $this;
    }

    /** @return Contact */
    function user() {
        return $this->user;
    }

    /** @param string $in
     * @return string */
    function _($in, ...$args) {
        return $this->conf->_($in, ...$args);
    }


    /** @param int|PaperOption $o
     * @return string */
    function option_key($o) {
        $opt = $o instanceof PaperOption ? $o : $this->conf->option_by_id($o);
        if ($opt) {
            return $this->json_fields ? $opt->json_key() : $opt->field_key();
        }
        return $o === DTYPE_COMMENT ? "comment" : "opt{$o}";
    }

    /** @param int|PaperOption $o
     * @param ?string $msg
     * @return MessageItem */
    function error_at_option($o, $msg) {
        return $this->error_at($this->option_key($o), $msg);
    }

    /** @param int|PaperOption $o
     * @param ?string $msg
     * @return MessageItem */
    function warning_at_option($o, $msg) {
        return $this->warning_at($this->option_key($o), $msg);
    }

    /** @param string $key
     * @return MessageItem */
    function syntax_error_at($key) {
        return $this->estop_at($key, "<0>Validation error [{$key}]");
    }

    /** Parse a list of tags, as in `UserStatus`. In `tags` and `change_tags`,
     * a tag prefixed with `-` is removed, and one prefixed with `+` is added.
     * Removing `all` removes all tags the user can edit.
     * @param mixed $x
     * @param 'tags'|'add_tags'|'remove_tags'|'change_tags' $key
     * @return list<string> */
    private function _normalize_tags($x, $key) {
        if (is_string($x)) {
            $x = Tagger::split($x);
        } else if (!is_array($x) || !array_is_list($x)) {
            $this->syntax_error_at($key);
            return [];
        }
        $tagger = new Tagger($this->user);
        $tl = [];
        foreach ($x as $t) {
            if (!is_string($t)) {
                $this->syntax_error_at($key);
                continue;
            }
            $pfx = "";
            // check syntax only, accepting chair tags and other users’
            // private tags (which exports contain); the AssignmentSet checks
            // whether this user may change them
            $flags = Tagger::ALLOWCONTACTID | Tagger::ALLOWCHAIR;
            if (($key === "tags" || $key === "change_tags")
                && strlen($t) > 1
                && ($t[0] === "-" || $t[0] === "+")) {
                $pfx = $t[0] === "-" ? "-" : "";
                $t = substr($t, 1);
            }
            if ($key === "remove_tags" || $pfx === "-") {
                $flags |= Tagger::NOVALUE;
            }
            if ($t === "") {
                continue;
            } else if (($flags & Tagger::NOVALUE) !== 0
                       && strcasecmp($t, "all") === 0) {
                $tl[] = "{$pfx}all";
            } else if ($tagger->check_syntax($t, $flags) !== false) {
                if ($this->include_tags !== "public"
                    || $this->conf->tags()->is_public(Tagger::tv_tag(ltrim($t, "#")))) {
                    $tl[] = $pfx . $t;
                }
            } else {
                $this->error_at($key, $tagger->error_ftext(true));
            }
        }
        return $tl;
    }

    /** @param PaperValue $ov */
    function append_messages_from($ov) {
        foreach ($ov->message_list() as $mi) {
            if ($mi->status === MessageSet::SUCCESS && !$mi->message) {
                // sentinel standing for "allow store"
                continue;
            }
            if ($this->json_fields && $mi->field) {
                $fk = $ov->option->field_key();
                if (str_starts_with($mi->field, $fk)
                    && (strlen($mi->field) === strlen($fk) || $mi->field[strlen($fk)] === ":")) {
                    $mi = $mi->with_field($ov->option->json_key() . substr($mi->field, strlen($fk)));
                }
            }
            $this->append_item($mi);
        }
    }

    /** @param ?list<int> $oids
     * @return list<MessageItem> */
    function decorated_message_list($oids = null) {
        $ms = [];
        foreach ($this->message_list() as $mi) {
            if (($mi->field ?? "") !== ""
                && (str_ends_with($mi->field, ":context") || $mi->status === MessageSet::INFORM)
                && !str_starts_with($mi->field, "status:")) {
                continue;
            }
            if ($mi->message !== ""
                && ($o = $this->conf->options()->option_by_key($mi->field))) {
                if ($oids !== null && !in_array($o->id, $oids, true)) {
                    continue;
                }
                $link = Ht::link(htmlspecialchars($o->edit_title()), "#" . $o->readable_formid());
                $mi = $mi->with(["message" => "<5>{$link}: " . $mi->message_as(5)]);
            }
            $ms[] = $mi;
        }
        return $ms;
    }

    /** @return string */
    function decorated_feedback_text() {
        return MessageSet::feedback_text($this->decorated_message_list());
    }


    /** @param int|PaperOption $dt
     * @return ?DocumentInfo */
    function upload_document($docj, $dt) {
        if ($dt instanceof PaperOption) {
            $dt = $dt->id;
        }
        // one importer per field (whose documents are uploaded together),
        // so that a field’s stored documents are indexed once per save
        // rather than once per uploaded document, one field at a time
        // (`doc_savef` and the import callbacks are fixed before a save)
        if (!$this->_importer || $this->_importer->dt !== $dt) {
            $this->_importer = new DocumentImporter($this->prow, $dt, $this->doc_savef, $this, $this->option_key($dt));
            $this->_importer->set_on_import($this->_on_document_import);
        }
        if (($doc = $this->_importer->upload_document($docj))) {
            $this->_docs[] = $doc;
        }
        return $doc;
    }


    /** @param object $istatusj
     * @param object $ipj
     * @param string $k
     * @return array{string,mixed} */
    private function _normalize_status_extract($istatusj, $ipj, $k) {
        $isjv = $istatusj->$k ?? null;
        $ipjv = $ipj->$k ?? null;
        if ($isjv !== null && $ipjv !== null && $isjv !== $ipjv) {
            $this->syntax_error_at("status:{$k}");
            $this->error_at($k);
        } else if ($ipjv !== null) {
            return [$k, $ipjv];
        } else if ($isjv !== null) {
            return ["status:{$k}", $isjv];
        }
        return [$k, null];
    }

    private function _normalize($ipj) {
        // Errors prevent saving
        $xpj = (object) [];

        // Status
        $xstatus = new PaperStatus_StatusInfo;
        if (isset($ipj->status) && is_object($ipj->status)) {
            $istatusstr = null;
            $istatusj = $ipj->status;
        } else {
            if (isset($ipj->status) && is_string($ipj->status)) {
                $istatusstr = $ipj->status;
            } else {
                $istatusstr = null;
            }
            $istatusj = (object) [];
        }
        foreach (["submitted", "draft", "withdrawn", "final_submitted"] as $k) {
            list($sk, $v) = $this->_normalize_status_extract($istatusj, $ipj, $k);
            if (is_bool($v)) {
                $xstatus->$k = $v;
            } else if ($v !== null) {
                $this->syntax_error_at($sk);
            }
        }
        if ($xstatus->submitted !== null || $xstatus->draft !== null) {
            $xstatus->draft = $xstatus->draft ?? !$xstatus->submitted;
            $xstatus->submitted = $xstatus->submitted ?? !$xstatus->draft;
        }
        foreach (["submitted_at", "withdrawn_at", "final_submitted_at",
                  "modified_at", "if_unmodified_since"] as $k) {
            list($sk, $v) = $this->_normalize_status_extract($istatusj, $ipj, $k);
            if ($v === null) {
                continue;
            } else if (is_numeric($v)) {
                $v = (float) $v;
                if ($v < 0) {
                    $this->error_at($sk, "<0>Invalid date");
                    continue;
                }
            } else if (is_string($v)) {
                $v = $this->conf->parse_time($v, Conf::$now);
                if ($v === false || $v < 0) {
                    $this->error_at($sk, "<0>Invalid date");
                    continue;
                } else {
                    $v = (float) $v;
                }
            } else if ($v === false) {
                $v = 0.0;
            } else {
                $this->syntax_error_at($sk);
                continue;
            }
            $xstatus->$k = $v;
        }
        list($sk, $v) = $this->_normalize_status_extract($istatusj, $ipj, "withdraw_reason");
        if (is_string($v)) {
            $xstatus->withdraw_reason = convert_to_utf8($v);
        } else if ($v !== null) {
            $this->syntax_error_at($sk);
        }
        if (in_array($istatusstr, ["submitted", "accepted", "accept", "deskrejected", "desk_reject", "deskreject", "rejected", "reject"], true)) {
            $xstatus->submitted = $xstatus->submitted ?? true;
            $xstatus->draft = $xstatus->draft ?? false;
            $xstatus->withdrawn = $xstatus->withdrawn ?? false;
        } else if ($istatusstr === "draft"
                   || $istatusstr === "inprogress") {
            $xstatus->submitted = $xstatus->submitted ?? false;
            $xstatus->draft = $xstatus->draft ?? true;
            $xstatus->withdrawn = $xstatus->withdrawn ?? false;
        } else if ($istatusstr === "withdrawn") {
            $xstatus->withdrawn = $xstatus->withdrawn ?? true;
        }
        $xstatus->submitted = $xstatus->submitted ?? $this->prow->timeSubmitted !== 0;
        $xstatus->draft = $xstatus->draft ?? !$xstatus->submitted;
        $xstatus->withdrawn = $xstatus->withdrawn ?? $this->prow->timeWithdrawn > 0;
        if ($xstatus->submitted !== !$xstatus->draft) {
            $this->error_at("status:draft", "<0>Draft status conflicts with submitted status");
        }
        $xpj->status = $xstatus;

        // Decision
        $idecision = $ipj->decision ?? null;
        if ($idecision !== null) {
            $decision_set = $this->conf->decision_set();
            if (is_int($idecision) && $decision_set->contains($idecision)) {
                $xpj->decision = $idecision;
            } else if (is_string($idecision)) {
                foreach ($decision_set as $dec) {
                    if (strcasecmp($dec->name, $idecision) === 0)
                        $xpj->decision = $dec->id;
                }
                if (!isset($xpj->decision)
                    && preg_match('/\A(?:unknown|undecided|none|\?|)\z/i', $idecision)) {
                    $xpj->decision = 0;
                }
            }
            if (!isset($xpj->decision)) {
                if (is_string($idecision) || is_int($idecision)) {
                    $this->warning_at("decision", "<0>Unknown decision ‘{$idecision}’");
                } else {
                    $this->syntax_error_at("decision");
                }
            }
        }

        // Submission class
        $isclass = $ipj->submission_class ?? $ipj->sclass ?? null;
        if ($isclass !== null) {
            if (!is_string($isclass)) {
                $this->syntax_error_at("submission_class");
            } else if (($sr = $this->conf->submission_round_by_tag($isclass))) {
                $xpj->submission_class = $sr->unnamed ? "" : $sr->tag;
            } else {
                $this->warning_at("submission_class", $this->_("<0>Unknown submission class ‘{}’", $isclass));
            }
        }

        // Tags
        if (isset($ipj->reset_tags) && $this->include_tags) {
            if (($x = friendly_boolean($ipj->reset_tags)) !== null) {
                $xpj->reset_tags = $x;
            } else {
                $this->syntax_error_at("reset_tags");
            }
        }
        foreach (["tags", "add_tags", "remove_tags", "change_tags"] as $k) {
            if (isset($ipj->$k) && $this->include_tags) {
                $xpj->$k = $this->_normalize_tags($ipj->$k, $k);
            }
        }

        // Ignore edit conditions during normalization
        $old_overrides = $this->user->add_overrides(Contact::OVERRIDE_EDIT_CONDITIONS);

        // Fields
        $ioptions = (object) [];
        if (isset($ipj->options)) {
            if (is_object($ipj->options)
                || (is_array($ipj->options) && !array_is_list($ipj->options))) {
                $ioptions = (object) $ipj->options;
            } else if (is_array($ipj->options)
                       && count($ipj->options) == 1
                       && is_object($ipj->options[0])) {
                $ioptions = $ipj->options[0];
            } else {
                $this->syntax_error_at("options");
            }
        }

        // `truncated` names fields an export cut at a word limit
        $itruncated = [];
        if (isset($ipj->truncated)) {
            if (is_object($ipj->truncated)
                || (is_array($ipj->truncated) && !array_is_list($ipj->truncated))) {
                $itruncated = (array) $ipj->truncated;
            } else {
                $this->syntax_error_at("truncated");
            }
        }

        $ikeys = [];
        foreach ($this->prow->form_fields() as $o) {
            if (!$this->user->allow_view_option($this->prow, $o)) {
                continue;
            }
            $k = $xk = $o->json_key();
            $j = $ipj->$xk ?? $ioptions->$xk ?? null;
            if ($j === null) {
                $xk = $o->field_key();
                $j = $ipj->$xk ?? $ioptions->$xk ?? null;
                if ($j === null) {
                    $xk = (string) $o->id;
                    $j = $ipj->$xk ?? null;
                }
            }
            if ($j !== null) {
                $xpj->$k = $j;
                $ikeys[$xk] = true;
                $band = $itruncated[$xk] ?? $itruncated[$k] ?? null;
                if ($band === "soft" || $band === "hard") {
                    $this->_truncated_fields[$o->id] = $band;
                }
            }
        }

        foreach ((array) $ioptions as $k => $v) {
            if (isset($xpj->$k)
                || isset($ikeys[$k])) {
                continue;
            }
            $omatch = $this->conf->options()->find($k);
            if ($omatch
                && $this->user->allow_view_option($this->prow, $omatch)
                && !isset($xpj->{$omatch->json_key()})) {
                $xpj->{$omatch->json_key()} = $v;
            } else {
                $this->_unknown_fields[] = $k;
            }
        }

        foreach ((array) $ipj as $k => $v) {
            if (isset($xpj->$k)
                || isset($ikeys[$k])
                || property_exists($xstatus, $k)
                || in_array($k, ["object", "pid", "id", "options", "status", "decision", "reviews", "comments", "reset_tags", "tags", "add_tags", "remove_tags", "change_tags", "submission_class", "sclass", "overlong", "truncated"], true)
                || $k[0] === "_"
                || $k[0] === "\$") {
                continue;
            }
            $omatch = $this->conf->options()->find($k);
            if ($omatch
                && $this->user->allow_view_option($this->prow, $omatch)
                && !isset($xpj->{$omatch->json_key()})) {
                $xpj->{$omatch->json_key()} = $v;
            } else {
                $this->_unknown_fields[] = $k;
            }
        }

        // load previous conflicts
        if (!$this->prow->is_new()) {
            foreach ($this->prow->conflict_types() as $uid => $ctype) {
                $this->_conflict_values[$uid] = [$ctype, 0, 0];
            }
        }

        $this->user->set_overrides($old_overrides);
        return $xpj;
    }

    /** @param PaperOption $field */
    function change_at($field) {
        if (!in_array($field, $this->_fdiffs, true)) {
            $this->_fdiffs[] = $field;
        }
        if (!$this->_documents_changed && $field->has_document()) {
            $this->_documents_changed = true;
        }
        if (!$field->deadline_exempt()) {
            $this->_deadline_field_changed = true;
        } else if ($field->id !== PaperOption::CONTACTSID) {
            $this->_exempt_field_changed = true;
        }
    }

    /** @param 'status'|'final_status'|'decision'|'tags' $field */
    private function status_change_at($field) {
        if (!in_array($field, $this->_xdiffs, true)) {
            $this->_xdiffs[] = $field;
        }
    }

    /** @param PaperOption $field */
    function request_resave($field) {
        $this->_resave_fields[] = $field;
    }

    /** @return bool */
    function has_change() {
        return !empty($this->_fdiffs) || !empty($this->_xdiffs);
    }

    /** @param string|PaperOption $field
     * @return bool */
    function has_change_at($field) {
        if (!is_string($field)) {
            return in_array($field, $this->_fdiffs, true);
        }
        if (in_array($field, $this->_xdiffs, true)) {
            return true;
        }
        foreach ($this->conf->find_all_fields($field, Conf::MFLAG_OPTION) as $f) {
            if (in_array($f, $this->_fdiffs, true))
                return true;
        }
        return false;
    }

    /** @param bool $full
     * @return list<string> */
    function change_list($full = false) {
        $s = [];
        if ($full && ($this->_save_status & (self::SSF_NEW | self::SSF_PIDFAIL)) === self::SSF_NEW) {
            $s[] = "new";
        }
        foreach ($this->_fdiffs ?? [] as $field) {
            $s[] = $field->json_key();
        }
        foreach ($this->_xdiffs ?? [] as $field) {
            $s[] = $field;
        }
        return $s;
    }

    /** @param bool $full
     * @return list<string>
     * @deprecated */
    function changed_keys($full = false) {
        return $this->change_list($full);
    }

    /** @return list<PaperOption> */
    function changed_fields() {
        return $this->_fdiffs;
    }

    /** @param PaperOption $opt */
    private function _check_field($pj, $opt) {
        $oj = $pj->{$opt->json_key()} ?? null;
        $editable = $this->user->can_edit_option($this->prow, $opt)
            || ($this->user->is_root_user() && $oj !== null);
        if (!$editable
            && ($oj === null || $this->ignore_unwritable_fields)) {
            return;
        }
        // text cut at a word limit: the soft cut loses visible text, so it
        // can't replace a stored value (but a new submission has none)
        $band = $oj !== null ? $this->_truncated_fields[$opt->id] ?? null : null;
        if (($band === "soft" && !$this->prow->is_new())
            || ($band !== null && !$editable)) {
            if ($editable) {
                $this->error_at($this->option_key($opt), $this->_("<0>Refusing to save truncated field"));
                $this->inform_at($this->option_key($opt), $this->_("<0>Request the paper with ‘word_limit=hard’ to edit it."));
            }
            return;
        } else if ($band === "hard") {
            $this->warning_at($this->option_key($opt), $this->_("<0>Text was cut at the hard word limit"));
        } else if ($band === "soft") {
            $this->warning_at($this->option_key($opt), $this->_("<0>Text was cut at the soft word limit"));
        }
        if ($oj === null) {
            $ov = null;
        } else if ($oj instanceof PaperValue) {
            assert($oj->prow === $this->prow);
            $ov = $oj;
        } else {
            $ov = $opt->parse_json_user($this->prow, $oj, $this->user);
        }
        if (!$editable) {
            if ($ov && !$ov->equals($this->prow->force_option($opt))) {
                $this->prow->failure_reason(["permission" => "field:edit", "option" => $opt])
                    ->append_to($this, $this->option_key($opt), MessageSet::ESTOP);
            }
            return;
        }
        if ($ov !== null) {
            $opt->value_check($ov, $this->user);
            if ($this->ignore_errors) {
                $ov->append_item(MessageItem::success(null));
            }
            if ($ov->allow_store()) {
                $opt->value_store($ov, $this);
                $this->prow->override_option($ov);
            } else if ($ov->has_error()) {
                // errors have been reported for this option
                $this->prow->force_option($opt)->error(null);
            }
        } else {
            $ov = $this->prow->force_option($opt);
            $opt->value_check($ov, $this->user);
        }
        $this->append_messages_from($ov);
    }

    private function _prepare_revive($pj) {
        if (($whynot = $this->user->perm_revive_paper($this->prow))) {
            $whynot->append_to($this, "status:withdrawn", MessageSet::ESTOP);
            $pj->status->withdrawn = true;
        } else {
            $this->prow->set_prop("timeWithdrawn", 0);
            if ($this->prow->timeSubmitted === -PaperInfo::SUBMITTED_AT_FOR_WITHDRAWN) {
                $this->prow->set_prop("timeSubmitted", Conf::$now);
            } else if ($this->prow->timeSubmitted < 0) {
                $this->prow->set_prop("timeSubmitted", -$this->prow->timeSubmitted);
            }
        }
    }

    private function _prepare_withdraw($pj) {
        if ($this->prow->base_prop("timeWithdrawn") <= 0) {
            $withdrawn_at = 0;
            if (isset($pj->status->withdrawn_at)
                && $this->user->privChair) {
                $withdrawn_at = $pj->status->withdrawn_at;
            }
            $this->prow->set_prop("timeWithdrawn", $withdrawn_at > 0 ? $withdrawn_at : Conf::$now);
            // clear options that reset on withdraw (e.g. author cert)
            foreach ($this->prow->form_fields() as $opt) {
                if (!$opt->reset_on_withdraw()
                    || $this->prow->force_option($opt)->value_count() === 0) {
                    continue;
                }
                $this->prow->override_option(PaperValue::make($this->prow, $opt));
                if (($pos = array_search($opt, $this->_fdiffs, true)) !== false) {
                    array_splice($this->_fdiffs, $pos, 1);
                }
                if (!in_array($opt, $this->_reset_fields, true)) {
                    $this->_reset_fields[] = $opt;
                }
            }
            // remove voting tags so people don't have phantom votes
            if (($tag_re = $this->conf->tags()->votish_tag_regex()) !== null) {
                foreach (Tagger::split_unpack($this->prow->all_tags_text()) as $tv) {
                    if (preg_match($tag_re, $tv[0])) {
                        $this->_tags_changed[] = [$tv[0], false];
                    }
                }
            }
        }
        if (isset($pj->status->withdraw_reason)) {
            $this->prow->set_prop("withdrawReason", UnicodeHelper::utf8_truncate_invalid(substr($pj->status->withdraw_reason, 0, 1024)));
        }
        if ($this->prow->base_prop("timeSubmitted") > 0) {
            $this->prow->set_prop("timeSubmitted", -$this->prow->base_prop("timeSubmitted"));
        } else if (isset($pj->status->submitted_at)
                   && $this->user->privChair
                   && $pj->status->submitted_at > 0) {
            $this->prow->set_prop("timeSubmitted", -$pj->status->submitted_at);
        }
    }

    private function _check_submit_required() {
        $pj_submitted = true;
        foreach ($this->prow->form_fields() as $opt) {
            if (!$opt->test_exists($this->prow)) {
                continue;
            }
            $ov = $this->prow->force_option($opt);
            $error_reported = $ov->has_error();
            if ($opt->value_check_required($ov)) {
                continue;
            }
            if (!$error_reported) {
                $this->append_messages_from($ov);
            }
            if ($this->prow->base_prop("timeSubmitted") <= 0) {
                $pj_submitted = false;
            } else if (!in_array($opt, $this->_submitted_problem_fields ?? [], true)) {
                $this->estop_at("status:submitted");
            }
        }
        return $pj_submitted;
    }

    private function _prepare_status($pj) {
        // check edit permission if there have been changes
        if ($this->_deadline_field_changed) {
            $whynot = $this->user->perm_edit_paper($this->prow);
        } else if ($this->_exempt_field_changed) {
            $whynot = $this->user->perm_edit_paper_state($this->prow);
        } else {
            $whynot = null;
        }
        if ($whynot) {
            $field = $pj->status->withdrawn ? "status:withdrawn" : "status:submitted";
            $whynot->append_to($this, $field, MessageSet::ESTOP);
        }

        // check withdraw status
        $pj_withdrawn = $this->prow->timeWithdrawn > 0;
        if ($pj->status->withdrawn
            && !$pj_withdrawn
            && $this->prow->base_prop("timeWithdrawn") <= 0) {
            if (($whynot = $this->user->perm_withdraw_paper($this->prow))) {
                $whynot->append_to($this, "status:withdrawn", 2);
            } else {
                $pj_withdrawn = true;
            }
        }
        if ($pj_withdrawn) {
            $this->_prepare_withdraw($pj);
            return;
        }

        // check and change submitted status
        $old_submitted = $this->prow->timeSubmitted > 0;
        $pj_submitted = $pj->status->submitted
            && (!$this->has_error() || $old_submitted);

        if ($pj_submitted) {
            $pj_submitted = $this->_check_submit_required();
        }

        if ($pj_submitted !== $old_submitted) {
            $method = $pj_submitted ? "perm_finalize_paper" : "perm_unsubmit_paper";
            if (($whynot = $this->user->$method($this->prow))) {
                $whynot->append_to($this, "status:submitted", MessageSet::ESTOP);
                $pj_submitted = $old_submitted;
            }
        }

        if (!$pj_submitted) {
            $this->prow->set_prop("timeSubmitted", 0);
            return;
        }

        $submitted_at = abs($this->prow->base_prop("timeSubmitted"));
        if (!$old_submitted
            && isset($pj->status->submitted_at)
            && $this->user->privChair) {
            $submitted_at = $pj->status->submitted_at;
        }
        if ($submitted_at <= 0
            || $submitted_at === PaperInfo::SUBMITTED_AT_FOR_WITHDRAWN) {
            $submitted_at = Conf::$now;
        }
        $this->prow->set_prop("timeSubmitted", $submitted_at);


        // track last author modification before review
        if (($this->prow->timeSubmittedReviewable === 0
             && !$old_submitted)
            || (($this->prow->user_prop_changed() || !empty($this->_fdiffs))
                && ($this->_save_status & self::SSF_ADMIN_UPDATE) === 0
                && empty($this->prow->all_reviews()))) {
            $this->prow->set_prop("timeSubmittedReviewable", Conf::$now);
        }
    }

    private function _prepare_status_change() {
        $old_withdrawn = $this->prow->base_prop("timeWithdrawn") > 0;
        $new_withdrawn = $this->prow->timeWithdrawn > 0;
        $old_submitted = $this->prow->base_prop("timeSubmitted") > 0;
        $new_submitted = $this->prow->timeSubmitted > 0;
        $this->_paper_submitted = !$new_withdrawn && $new_submitted;
        if ($old_withdrawn !== $new_withdrawn
            || $old_submitted !== $new_submitted) {
            $this->status_change_at("status");
        }
    }

    private function _prepare_decision($pj) {
        if (!isset($pj->decision)
            || !$this->user->can_set_decision($this->prow)) {
            return;
        }
        if ($this->prow->outcome !== $pj->decision) {
            $this->prow->set_prop("outcome", $pj->decision);
            // reset acceptance notification when leaving accept-class
            if ($this->prow->timeAcceptNotified > 0 && $pj->decision <= 0) {
                $this->prow->set_prop("timeAcceptNotified", 0);
            }
            $this->status_change_at("decision");
        }
    }

    /** Prepare tag changes, which are applied by an AssignmentSet after the
     * submission is saved, as in `UserStatus`. `reset_tags` first removes the
     * tags the user can edit; `tags` and `change_tags` add, change, and (with
     * `-tag`) remove tags; `add_tags` and `remove_tags` add and remove them.
     * A submission class, which is a tag, is applied last, so it wins. */
    private function _prepare_tags($pj) {
        $tas = [];
        $clears = [];
        if (!empty($pj->reset_tags)) {
            $clears[] = "all";
        }
        foreach ($pj->remove_tags ?? [] as $t) {
            $clears[] = $t;
        }
        foreach ($clears as $t) {
            $this->_append_tag_clear($tas, $t);
        }
        foreach ($pj->add_tags ?? [] as $t) {
            $tas[] = $t;
        }
        foreach (array_merge($pj->tags ?? [], $pj->change_tags ?? []) as $t) {
            if (str_starts_with($t, "-")) {
                $this->_append_tag_clear($tas, substr($t, 1));
            } else {
                $tas[] = $t;
            }
        }
        $any = !empty($clears) || !empty($pj->add_tags) || !empty($pj->tags)
            || !empty($pj->change_tags);
        $this->_tag_fields = $any ? ["tags"] : [];
        if (isset($pj->submission_class)) {
            $sr = $this->prow->submission_round();
            if (strcasecmp($sr->unnamed ? "" : $sr->tag, $pj->submission_class) !== 0) {
                $this->_tag_fields[] = "submission_class";
            }
            foreach ($this->conf->submission_round_list() as $sr) {
                if (!$sr->unnamed) {
                    $tas[] = strcasecmp($sr->tag, $pj->submission_class) === 0 ? $sr->tag : "{$sr->tag}#clear";
                }
            }
        }
        $this->_tag_assignments = $tas;
    }

    /** Append an assignment that removes `$t` to `$tas`. When only public
     * tags are changed, `all` removes only the public tags the user can edit.
     * @param list<string> &$tas
     * @param string $t */
    private function _append_tag_clear(&$tas, $t) {
        if (strcasecmp($t, "all") !== 0 || $this->include_tags !== "public") {
            $tas[] = "{$t}#clear";
            return;
        }
        $dt = $this->conf->tags();
        foreach (Tagger::split_unpack($this->prow->sorted_editable_tags($this->user)) as $tv) {
            if ($dt->is_public($tv[0]))
                $tas[] = "{$tv[0]}#clear";
        }
    }

    private function _prepare_final_status($pj) {
        if (!isset($pj->status->final_submitted)
            || !$this->conf->allow_final_versions()
            || $this->prow->outcome <= 0
            || !$this->user->can_view_decision($this->prow)
            || /* XXX not exactly the same check as override_deadlines */
               (!$this->prow->submission_round()->time_edit_final(true)
                && !$this->user->allow_manage($this->prow))) {
            return;
        }

        $old_finalsub = ($this->prow->timeFinalSubmitted ?? 0) > 0;
        $pj_finalsub = $pj->status->final_submitted;
        if ($pj_finalsub !== $old_finalsub
            && ($whynot = $this->user->perm_edit_paper($this->prow))) {
            $whynot->append_to($this, "final_status", 3);
            $finalsub = $old_finalsub;
        }

        if ($pj_finalsub === $old_finalsub) {
            return;
        }

        if ($pj_finalsub) {
            $finalsub_at = $this->prow->timeFinalSubmitted ?? 0;
            if (!$old_finalsub
                && isset($pj->status->final_submitted_at)
                && $this->user->privChair) {
                $finalsub_at = $pj->status->final_submitted_at;
            }
            if ($finalsub_at <= 0) {
                $finalsub_at = Conf::$now;
            }
        } else {
            $finalsub_at = 0;
        }
        $this->prow->set_prop("timeFinalSubmitted", $finalsub_at);
        $this->status_change_at("final_status");
    }

    /** @param int $bit */
    function clear_conflict_values($bit) {
        $this->_conflict_changemask |= $bit;
        foreach ($this->_conflict_values as &$cv) {
            $cv[1] |= $bit;
            $cv[2] &= ~$bit;
        }
    }

    /** @param Author|Contact $au
     * @return ?Contact */
    private function _make_user_author($au) {
        if (strcasecmp($au->email, $this->user->email) === 0) {
            $this->user->ensure_account_here();
            if ($this->user->contactId > 0) {
                return $this->user;
            }
        }
        if (!$this->conf->external_login()
            && !Contact::is_plausible_author_email($au->email, false)) {
            return null;
        }
        $j = $au->unparse_nea_json();
        $j["disablement"] = Contact::CF_PLACEHOLDER;
        return Contact::make_keyed($this->conf, $j)->store(0, $this->user);
    }

    /** @param Author|Contact $au
     * @param int $ctype
     * @return ?Contact */
    private function _make_user($au, $ctype) {
        $uu = $this->conf->user_by_email($au->email, USER_SLICE);
        if (!$uu && $ctype >= CONFLICT_AUTHOR) {
            $uu = $this->_make_user_author($au);
        }
        if (!$uu) {
            return null;
        }
        if ($uu->is_placeholder() || $uu === $this->user) {
            $uu->set_prop("firstName", $au->firstName, 2);
            $uu->set_prop("lastName", $au->lastName, 2);
            $uu->set_prop("affiliation", $au->affiliation, 2);
            if ($uu->prop_changed()) {
                $uu->save_prop();
                $uu->export_prop(1);
            }
        }
        return $uu;
    }

    /** @param Contact|Author|string $u
     * @param int $mask
     * @param int $new
     * @return void */
    function update_conflict_value($u, $mask, $new) {
        assert(($new & $mask) === $new);
        if (is_string($u) || $u->contactId <= 0) {
            $au = is_string($u) ? Author::make_email($u) : $u;
            $u = $this->_make_user($au, $new);
        }
        if (!$u || $u->contactId <= 0) {
            return;
        }
        $uid = $u->contactId;
        if (!isset($this->_conflict_values[$uid])) {
            $this->_conflict_values[$uid] = [0, 0, 0];
        }
        $cv = &$this->_conflict_values[$uid];
        $old = self::new_conflict_value($cv);
        if ($mask === Conflict::FM_PC) {
            $new = Conflict::apply_pc($old, $new, ($this->_save_status & self::SSF_ADMIN_UPDATE) !== 0);
        }
        if (($old & $mask) !== $new) {
            $cv[1] |= $mask;
            $cv[2] = ($cv[2] & ~$mask) | $new;
            $this->_conflict_changemask |= ($cv[0] ^ $cv[2]) & $mask;
        }
    }

    function checkpoint_conflict_values() {
        $a = [];
        foreach ($this->_conflict_values as $uid => $cv) {
            if (($nv = self::new_conflict_value($cv)) !== 0)
                $a[] = "{$uid} {$nv}";
        }
        $s = join(",", $a);
        if ($s !== $this->prow->allConflictType) {
            $this->prow->set_prop("allConflictType", $s);
        }
    }

    /** @param ?array{int,int,int} $cv
     * @return int */
    static private function new_conflict_value($cv) {
        return $cv ? ($cv[0] & ~$cv[1]) | $cv[2] : 0;
    }

    private function _apply_primary_authors() {
        // must apply authors to distinguish actual authors from
        // leftover primaryContactId markers
        if (!in_array(PaperOption::AUTHORSID, $this->prow->overridden_option_ids(), true)) {
            $ov = $this->prow->force_option(PaperOption::AUTHORSID);
            /** @phan-suppress-next-line PhanUndeclaredMethod */
            $ov->option->value_save_conflict_values($ov, $this);
        }

        $pchanges = [];
        foreach ($this->_conflict_values as $uid => &$cv) {
            $ncav = self::new_conflict_value($cv)
                & (CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
            if ($ncav === 0) {
                continue;
            }
            if ($ncav === CONFLICT_AUTHOR
                && ($cv[0] & CONFLICT_CONTACTAUTHOR) !== 0) {
                // can’t remove as contact if still on author list
                $cv[2] |= CONFLICT_CONTACTAUTHOR;
                $ncav |= CONFLICT_CONTACTAUTHOR;
            }
            // record upcoming changes to primary
            $uu = $this->conf->user_by_id($uid, USER_SLICE);
            if ($uu && $uu->primaryContactId > 0) {
                $pchanges[] = [$uid, $uu->primaryContactId, $ncav];
            }
        }
        unset($cv);

        foreach ($pchanges as [$uid, $puid, $ncav]) {
            // add authorship to primary
            $cv = &$this->_conflict_values[$uid];
            $pcv = &$this->_conflict_values[$puid];
            $pcv = $pcv ?? [0, 0, 0];
            $pcv[1] |= $ncav;
            $pcv[2] |= $ncav;
            // newly-added secondary contact redirects to primary, unless:
            // 1. added by user with same primary
            // 2. added by chair, and primary is already contact
            if (($cv[0] & CONFLICT_CONTACTAUTHOR) === 0
                && ($ncav & CONFLICT_CONTACTAUTHOR) !== 0
                && $puid !== $this->user->contactId
                && $puid !== $this->user->primaryContactId
                && (!$this->user->privChair
                    || ($pcv[0] & CONFLICT_CONTACTAUTHOR) === 0)) {
                $cv[1] |= CONFLICT_CONTACTAUTHOR;
                $cv[2] &= ~CONFLICT_CONTACTAUTHOR;
            }
            unset($cv, $pcv);
        }

        $this->checkpoint_conflict_values();
    }

    /** @return int */
    private function _conflict_changed_bits() {
        $changes = 0;
        foreach ($this->_conflict_values ?? [] as $cv) {
            $changes |= $cv[0] ^ self::new_conflict_value($cv);
        }
        return $changes;
    }

    /** @return bool */
    private function _check_conflict_diff() {
        $changes = $this->_conflict_changed_bits();
        if (($changes & (CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR)) !== 0) {
            $this->change_at($this->conf->option_by_id(PaperOption::CONTACTSID));
        }
        if (($changes & Conflict::FM_PC) !== 0) {
            $this->change_at($this->conf->option_by_id(PaperOption::PCCONFID));
        }
        return ($changes & (Conflict::FM_PC | CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR)) !== 0;
    }

    /** @return list<int> */
    private function _dids() {
        $dids = [];
        foreach ($this->_docs as $doc) {
            $dids[] = $doc->paperStorageId;
        }
        return $dids;
    }

    /** @param bool $delete_docs */
    private function _invalidate_uploaded_documents($delete_docs) {
        if (empty($this->_docs)) {
            return;
        }
        // We delete newly-uploaded documents only in case of dry runs.
        // If the save fails for another reason, tombstone rows for the
        // uploaded documents remain in the database forever.
        $inactive_dids = $delete_dids = [];
        foreach ($this->_docs as $doc) {
            if ($doc->was_inserted() && $delete_docs) {
                $delete_dids[] = $doc->paperStorageId;
            } else if ($doc->was_inserted()) {
                $inactive_dids[] = $doc->paperStorageId;
            }
            $doc->abort_prop();
        }
        $pidch = $this->prow->is_new() ? "paperId=-1, " : "";
        $pidmatch = $this->prow->is_new() ? "" : "paperId={$this->prow->paperId} and ";
        if (!empty($delete_dids)) {
            $this->conf->qe("delete from PaperStorage where {$pidmatch}paperStorageId?a", $delete_dids);
        }
        if (!empty($inactive_dids)) {
            $this->conf->qe("update PaperStorage set {$pidch}inactive=1 where {$pidmatch}paperStorageId?a", $inactive_dids);
        }
    }

    private function _check_contacts_last() {
        // if creating a paper, user has account here
        if ($this->user->has_email()) {
            $this->user->ensure_account_here();
        }

        // if creating a paper, user becomes contact;
        // if user removes self from author list, user becomes contact
        if ($this->user->contactId > 0
            && !$this->user->allow_manage($this->prow)) {
            $cv = $this->_conflict_values[$this->user->contactId] ?? null;
            $ncv = self::new_conflict_value($cv);
            if (($ncv & CONFLICT_CONTACTAUTHOR) === 0
                && ($this->prow->is_new()
                    || ($ncv & CONFLICT_AUTHOR) === 0)) {
                $this->update_conflict_value($this->user, CONFLICT_CONTACTAUTHOR, CONFLICT_CONTACTAUTHOR);
                $this->checkpoint_conflict_values();
            }
        }

        // primary contacts require work
        if (($this->_conflict_changemask & (CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR)) !== 0) {
            $this->_apply_primary_authors();
        }

        // exit if no change
        if (!$this->_check_conflict_diff()) {
            return;
        }

        // save diffs if change
        $this->_conflict_ins = $this->_author_change_cids = [];
        foreach ($this->_conflict_values as $uid => $cv) {
            if ($cv[1] === 0) { // no changes requested
                continue;
            }
            $ncv = self::new_conflict_value($cv);
            if (($cv[0] ^ $ncv) & (CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR)) {
                $this->_author_change_cids[] = $uid;
            }
            $this->_conflict_ins[] = [$uid, $cv[1], $cv[2]];
        }
    }

    /** @return bool */
    private function _reset(PaperInfo $prow) {
        assert($prow->paperId !== -1);
        parent::clear();
        $this->prow = $prow;
        $this->paperId = $this->saved_prow = $this->title = null;
        $this->_fdiffs = $this->_reset_fields = $this->_xdiffs = [];
        $this->_submitted_problem_fields = null;
        if ($prow->timeSubmitted > 0) {
            $this->_prepare_submitted_problem_fields();
        }
        $this->_unknown_fields = $this->_resave_fields = null;
        $this->_truncated_fields = [];
        $this->_conflict_changemask = 0;
        $this->_conflict_values = [];
        $this->_conflict_ins = $this->_created_contacts = null;
        $this->_author_change_cids = null;
        $this->_paper_submitted = false;
        $this->_documents_changed = false;
        $this->_deadline_field_changed = $prow->is_new();
        $this->_exempt_field_changed = false;
        $this->_docs = $this->_tags_changed = $this->_tag_assignments = [];
        $this->_tag_fields = [];
        $this->_importer = null;
        $this->_save_status = 0;
        if ($this->user->can_manage($this->prow)) {
            $this->_save_status |= self::SSF_ADMIN_UPDATE;
        }
        if (!$prow->is_new()) {
            if ($prow->viewable_phase($this->user) === PaperInfo::PHASE_FINAL) {
                $this->_save_status |= self::SSF_FINAL_PHASE;
            }
            return true;
        }
        // from here on, new paper
        $this->_save_status |= self::SSF_NEW;
        if ($prow->paperId === 0) {
            $this->prow->set_prop("paperId", $this->conf->id_randomizer()->reserve(DatabaseIDRandomizer::PAPERID));
        } else if (!$this->user->privChair) {
            $this->user->no_paper_whynot($prow->paperId)->append_to($this, null, MessageSet::ESTOP);
            $this->_save_status |= self::SSF_PIDFAIL;
            return false;
        }
        foreach (Tagger::split_unpack($prow->all_tags_text()) as $tv) {
            $this->_tags_changed[] = $tv;
        }
        return true;
    }

    /** @param ?PaperInfo $prow
     * @return bool */
    function prepare_save_paper_web(Qrequest $qreq, $prow) {
        if (!$this->_reset($prow ?? PaperInfo::make_new($this->user, $qreq->sclass))) {
            return false;
        }
        // Tests often provide a Qrequest without a user; tolerate that.
        // Otherwise, our user must be the same as the Qrequest’s.
        if (!$qreq->user()) {
            $qreq->set_user($this->user);
        }
        assert($qreq->user()->contactXid === $this->user->contactXid);
        $this->json_fields = $this->override_json_fields ?? false;
        $pj = (object) [];

        // Status
        $pjs = $pj->status = (object) [];
        $phase = $qreq["status:phase"];
        if ($phase === "contacts") {
            // do not change submitted/draft state
        } else if ($phase === "final") {
            $pjs->phase = "final";
            $pjs->final_submitted = $pjs->submitted = true;
            $pjs->draft = false;
        } else if ($qreq["status:submit"]) {
            $pjs->submitted = true;
            $pjs->draft = false;
        } else if ($qreq["has_status:submit"]) {
            $pjs->submitted = false;
            $pjs->draft = true;
        }
        $ius = $qreq["if_unmodified_since"] ?? $qreq["status:if_unmodified_since"];
        if ($ius !== null) {
            $ius = is_string($ius) && ctype_digit($ius) ? intval($ius) : $ius;
            $pjs->if_unmodified_since = $ius;
        }

        // Fields
        $want_final = ($phase === "final"
                       || ($phase === "contacts"
                           && $this->prow->phase() === PaperInfo::PHASE_FINAL))
            && $this->user->can_view_decision($this->prow);
        foreach ($this->prow->form_fields() as $o) {
            if (($qreq["has_{$o->formid}"] || isset($qreq[$o->formid]))
                && (!$o->is_final() || $want_final)
                && ($phase !== "contacts" || $o->deadline_exempt())) {
                // Do not test_editable yet; we test_editable in check_field.
                // This is an arguable semantics decision -- one could say that
                // a field should be editable only if the *previous version*
                // of the paper allowed the edit.
                $pj->{$o->json_key()} = $o->parse_qreq($this->prow, $qreq);
            }
        }

        return $this->_finish_prepare($pj);
    }

    /** @param object $pj
     * @param ?PaperInfo $prow
     * @return bool */
    function prepare_save_paper_json($pj, $prow = null) {
        assert(is_object($pj));

        if (isset($pj->object) && $pj->object !== "paper") {
            $this->error_at("object", "<0>Object type mismatch");
            return false;
        }
        $pid = $pj->pid ?? $pj->id ?? null;
        $pidkey = isset($pj->id) && !isset($pj->pid) ? "id" : "pid";
        if ($pid === null && $prow) {
            $pid = $prow->paperId;
        } else if ($pid === "new" || (is_int($pid) && $pid <= 0)) {
            $pid = null;
        }
        if ($pid !== null && (!is_int($pid) || $pid > PaperInfo::PID_MAX)) {
            $this->syntax_error_at($pidkey);
            return false;
        } else if ($prow && $pid !== $prow->paperId) {
            $this->error_at($pidkey, $this->_("<0>{Submission} ID does not match"));
            return false;
        }

        if (($pj->error ?? null) || ($pj->error_html ?? null)) {
            $this->error_at("error", $this->_("<0>Refusing to save {submission} with error"));
            return false;
        }

        if (!$prow && $pid !== null) {
            $prow = $this->conf->paper_by_id($pid, $this->user, ["topics" => true, "options" => true, "allConflictType" => true]);
        }
        if (!$prow) {
            $sclass = $pj->submission_class ?? $pj->sclass ?? null;
            $prow = PaperInfo::make_new($this->user, is_string($sclass) ? $sclass : null);
            if ($pid !== null) {
                $prow->set_prop("paperId", $pid);
            }
        }
        if (!$this->_reset($prow)) {
            return false;
        }
        $this->json_fields = $this->override_json_fields ?? true;
        assert($pid === null || $this->prow->paperId === $pid);

        return $this->_finish_prepare($pj);
    }

    /** @param object $pj
     * @return bool */
    private function _finish_prepare($pj) {
        $old_viewer = $this->conf->swap_viewer($this->user);
        try {
            if ($this->_normalize_and_check($pj)) {
                return true;
            }
            $this->abort_save();
            return false;
        } finally {
            $this->prow->clear_updating();
            $this->conf->swap_viewer($old_viewer);
        }
    }

    /** @return bool */
    private function _new_paper_is_empty() {
        foreach ($this->_fdiffs as $opt) {
            if ($opt->id === PaperOption::ANONYMITYID) {
                continue;
            }
            if ($opt->id === PaperOption::AUTHORSID
                && (!$this->prow->authorInformation
                    || $this->prow->authorInformation === Author::make_user($this->user)->unparse_tabbed())) {
                continue;
            }
            return false;
        }
        return true;
    }

    private function _prepare_submitted_problem_fields() {
        foreach ($this->prow->form_fields() as $opt) {
            if ($opt->test_exists($this->prow)) {
                $ov = $this->prow->force_option($opt);
                if (!$opt->value_check_required($ov)) {
                    $this->_submitted_problem_fields[] = $opt;
                    $ov->clear_messages();
                }
            }
        }
    }

    /** @param object $pj
     * @return bool */
    private function _normalize_and_check($pj) {
        assert(($this->_save_status & self::SSF_PREPARED) === 0);
        $pid = $this->prow->is_new() ? "new" : $this->prow->paperId;
        $perm = $this->user->perm_view_paper($this->prow, false, $pid);
        if (!$perm && !$this->user->allow_edit_paper($this->prow)) {
            $perm = $this->user->perm_edit_paper($this->prow)
                ?? $this->user->perm_allow_edit_paper($this->prow);
        }
        if ($perm) {
            $perm->append_to($this, null, MessageSet::ESTOP);
            return false;
        }

        // normalize and check format
        $pj = $this->_normalize($pj);
        if ($this->has_error()) {
            return false;
        }

        // potentially revive, mark updating status
        if ($this->prow->timeWithdrawn > 0 && !$pj->status->withdrawn) {
            $this->_prepare_revive($pj);
        }
        $this->prow->set_updating($pj->status->submitted && !$pj->status->withdrawn);

        // check fields
        foreach ($this->prow->form_fields() as $opt) {
            $this->_check_field($pj, $opt);
        }
        if (!empty($this->_unknown_fields)) {
            natcasesort($this->_unknown_fields);
            $this->warning_at("options", $this->_("<0>Ignoring unknown fields {:list}", $this->_unknown_fields));
        }
        if ($this->problem_status() >= MessageSet::ESTOP) {
            return false;
        }

        // reconcile fields
        for ($round = 0; $round !== 10; ) {
            $again = false;
            foreach ($this->prow->form_fields() as $opt) {
                $ov = $this->prow->force_option($opt);
                if (($nov = $opt->value_reconcile($ov, $this))) {
                    $opt->value_check($nov, $this->user);
                    assert($nov->allow_store());
                    $opt->value_store($nov, $this);
                    $this->prow->override_option($nov);
                    $again = true;
                }
            }
            $round = $again ? $round + 1 : 10;
        }

        // prepare fields for saving, mark changed fields
        foreach ($this->prow->overridden_option_ids() as $oid) {
            $ov = $this->prow->option($oid);
            if ($ov->allow_store()) {
                $ov->option->value_save($ov, $this);
                if ($oid !== PaperOption::CONTACTSID
                    && $oid !== PaperOption::PCCONFID
                    && !$ov->equals($this->prow->base_option($oid))) {
                    $this->change_at($ov->option);
                }
            }
        }
        // PC conflict changes are subject to the deadline (contact changes are not)
        if (($this->_conflict_changed_bits() & Conflict::FM_PC) !== 0) {
            if ($this->conf->option_by_id(PaperOption::PCCONFID)->deadline_exempt()) {
                $this->_exempt_field_changed = true;
            } else {
                $this->_deadline_field_changed = true;
            }
        }

        // prepare non-fields for saving
        $this->_prepare_status($pj);
        $this->_prepare_status_change();
        $this->_prepare_decision($pj);
        $this->_prepare_final_status($pj);
        $this->_prepare_tags($pj);
        $this->_check_tag_assignments();

        // correct blindness setting
        if ($this->conf->submission_blindness() !== Conf::BLIND_OPTIONAL) {
            $want_blind = $this->conf->submission_blindness() !== Conf::BLIND_NEVER;
            if ($this->prow->blind !== $want_blind) {
                $this->prow->set_prop("blind", $want_blind ? 1 : 0);
                $this->change_at($this->conf->option_by_id(PaperOption::ANONYMITYID));
            }
        }

        // don't save if transaction required
        if (isset($pj->status->if_unmodified_since)
            && $pj->status->if_unmodified_since < $this->prow->timeModified) {
            $this->estop_at("if_unmodified_since", $this->_("<5><strong>Edit conflict</strong>: The {submission} was edited concurrently"));
            $this->estop_at("status:if_unmodified_since");
        }

        // don't save if not allowed
        if ($this->problem_status() >= MessageSet::ESTOP) {
            $this->_check_conflict_diff(); // to ensure diffs are ok
            return false;
        }

        // don't save if creating a mostly-empty paper
        if ($this->prow->is_new()
            && $this->_new_paper_is_empty()) {
            $this->error_at(null, $this->_("<0>Empty {submission}. Please fill out the fields and try again"));
            return false;
        }

        // validate contacts
        $this->_check_contacts_last();
        $this->_save_status |= self::SSF_PREPARED;
        return true;
    }


    /** @param bool $delete_docs */
    function abort_save($delete_docs = false) {
        if (($this->_save_status & (self::SSF_SAVED | self::SSF_ABORTED)) === 0) {
            $this->_save_status |= self::SSF_ABORTED;
            // preparation may fail before `$this->prow` is set
            if (!$this->ignore_errors && $this->prow) {
                $this->prow->abort_prop();
                $this->prow->remove_option_overrides();
            }
            $this->_invalidate_uploaded_documents($delete_docs);
        }
    }


    private function _update_joindoc() {
        if ($this->prow->finalPaperStorageId > 1) {
            $jointype = DTYPE_FINAL;
            $new_joinid = $this->prow->finalPaperStorageId;
        } else {
            $jointype = DTYPE_SUBMISSION;
            $new_joinid = $this->prow->paperStorageId;
        }

        $old_fpsid = $this->prow->base_prop("finalPaperStorageId");
        $old_psid = $this->prow->base_prop("paperStorageId");
        if ($new_joinid === ($old_fpsid <= 1 ? $old_psid : $old_fpsid)) {
            return;
        }

        $new_joindoc = null;
        foreach ($this->_docs as $doc) {
            if ($doc->documentType === $jointype
                && $doc->paperStorageId === $new_joinid)
                $new_joindoc = $doc;
        }

        if ($new_joindoc) {
            $this->prow->set_prop("size", $new_joindoc->size());
            $this->prow->set_prop("mimetype", $new_joindoc->mimetype);
            $this->prow->set_prop("sha1", $new_joindoc->is_placeholder() ? "" : $new_joindoc->binary_hash());
            $this->prow->set_prop("timestamp", $new_joindoc->timestamp);
        } else {
            $this->prow->set_prop("size", -1);
            $this->prow->set_prop("mimetype", "");
            $this->prow->set_prop("sha1", "");
            $this->prow->set_prop("timestamp", 0);
        }
        $this->prow->set_prop("pdfFormatStatus", 0);
    }

    /** @return array{list<string>,list<null|int|float|string>} */
    private function _sql_prop() {
        if ($this->prow->is_new()) {
            // ensure properties are set non-null
            foreach (["title", "abstract", "authorInformation"] as $prop) {
                $this->prow->_old_prop[$prop] = "";
            }
        }
        $qf = $qv = [];
        foreach ($this->prow->_old_prop as $prop => $v) {
            if ($prop === "topicIds" || $prop === "allConflictType") {
                continue;
            }
            $qf[] = "{$prop}=?";
            $qv[] = $this->prow->prop($prop);
        }
        return [$qf, $qv];
    }

    /** @return bool */
    private function _execute_update() {
        list($qf, $qv) = $this->_sql_prop();
        if ($this->prow->is_new()) {
            $result = $this->conf->qe_apply("insert into Paper set " . join(", ", $qf) . " on duplicate key update title=title", $qv);
        } else {
            $qv[] = $this->prow->paperId;
            $result = $this->conf->qe_apply("update Paper set " . join(", ", $qf) . " where paperId=?", $qv);
        }
        if ($result->is_error()) {
            $action = $this->prow->is_new() ? "create" : "update";
            $this->error_at(null, $this->_("<0>Could not {$action} {submission}"));
            return false;
        }
        if ($result->affected_rows === 0) {
            if ($this->prow->is_new()) {
                $this->error_at(null, $this->_("<0>Edit conflict"));
                return false;
            } else if (!$this->conf->fetch_ivalue("select exists(select * from Paper where paperId=?) from dual", $this->prow->paperId)) {
                $this->error_at(null, $this->_("<0>{Submission} #{} has been deleted", $this->prow->paperId));
                return false;
            }
        }
        $this->paperId = $this->prow->paperId;
        return true;
    }

    private function _execute_tags() {
        $ins = $del = [];
        foreach ($this->_tags_changed as $tv) {
            if ($tv[1] === false) {
                $del[] = $tv[0];
            } else {
                $ins[] = [$this->paperId, $tv[0], $tv[1]];
            }
        }
        if (!empty($del)) {
            $this->conf->qe("delete from PaperTag where paperId=? and tag?a", $this->paperId, $del);
        }
        if (!empty($ins)) {
            $this->conf->qe("insert into PaperTag (paperId, tag, tagIndex) values ?v", $ins);
        }
    }

    /** Return an AssignmentSet that makes this save’s tag changes to `$prow`,
     * or null if there are none or the user cannot edit `$prow`’s tags. As
     * with decisions, tag changes from such users are ignored.
     * @return ?AssignmentSet */
    private function _tag_assignment_set(?PaperInfo $prow) {
        if (empty($this->_tag_assignments)
            || !$prow
            || !$this->user->can_edit_some_tag($prow)) {
            return null;
        }
        $csv = (new CsvGenerator)->select(["paper", "action", "tag"]);
        foreach ($this->_tag_assignments as $t) {
            $csv->add_row([$prow->paperId, "tag", $t]);
        }
        $aset = new AssignmentSet($this->user);
        $aset->enable_papers($prow);
        $aset->parse($csv->unparse());
        return $aset;
    }

    /** Record whether `$aset` changes tags, and report its problems as
     * warnings (tag changes do not prevent saving). A null `$aset` means the
     * user cannot edit the submission’s tags, so their changes are ignored.
     * @param ?AssignmentSet $aset
     * @param bool $changed */
    private function _account_tag_assignment_set($aset, $changed) {
        if ($changed) {
            $this->status_change_at("tags");
        } else if (($i = array_search("tags", $this->_xdiffs, true)) !== false) {
            array_splice($this->_xdiffs, $i, 1);
        }
        $mis = [];
        foreach ($aset ? $aset->message_list() : [] as $mi) {
            $mis[] = $mi->with_field("tags")
                ->with_landmark(null)
                ->with_max_status(MessageSet::WARNING);
        }
        foreach ($aset ? [] : $this->_tag_fields as $f) {
            if ($f === "tags") {
                $mis[] = MessageItem::warning_at("tags", $this->_("<0>Tag changes ignored because you can’t edit this {submission}’s tags"));
            } else {
                $mis[] = MessageItem::warning_at("submission_class", $this->_("<0>{Submission} class change ignored because you can’t edit this {submission}’s tags"));
            }
        }
        foreach ($mis as $mi) {
            if ($this->message_index($mi) === false) {
                $this->append_item($mi);
            }
        }
    }

    /** Check tag changes before saving, so that the change list (including
     * for dry runs) reports them. Existing submissions are checked against
     * their stored tags. The user creating a new submission is provisionally
     * its contact, so unless they override conflicts, they cannot change its
     * tags. Tag changes this check ignores are also ignored when saving. */
    private function _check_tag_assignments() {
        if (empty($this->_tag_assignments)) {
            return;
        }
        if ($this->prow->is_new()) {
            $aset = $this->_tag_assignment_set($this->prow);
        } else {
            $aset = $this->_tag_assignment_set($this->conf->paper_by_id($this->prow->paperId, $this->user));
        }
        $this->_account_tag_assignment_set($aset, $aset && !$aset->has_error() && !$aset->is_empty());
        if (!$aset) {
            $this->_tag_assignments = [];
        }
    }

    /** Apply tag changes to the saved submission. */
    private function _execute_tag_assignments() {
        if (empty($this->_tag_assignments)) {
            return;
        }
        $aset = $this->_tag_assignment_set($this->conf->paper_by_id($this->paperId, $this->user));
        $this->_account_tag_assignment_set($aset, $aset && $aset->execute() && !$aset->is_empty());
    }

    private function _execute_topics() {
        if (!$this->prow->prop_changed("topicIds")) {
            return;
        }
        $ti = [];
        foreach ($this->prow->topic_list() as $tid) {
            $ti[] = [$this->paperId, $tid];
        }
        $this->conf->qe("delete from PaperTopic where paperId=?", $this->paperId);
        if (!empty($ti)) {
            $this->conf->qe("insert into PaperTopic (paperId, topicId) values ?v", $ti);
        }
    }

    private function _execute_options() {
        $del = $ins = [];
        foreach ($this->_fdiffs as $opt) {
            if ($opt->id <= 0) {
                continue;
            }
            $ov = $this->prow->option($opt);
            $del[] = $opt->id;
            $dl = $ov->data_list();
            foreach ($ov->value_list() as $i => $v) {
                $qv0 = [$this->paperId, $opt->id, $v, null, null];
                if ($dl[$i] !== null) {
                    $qv0[strlen($dl[$i]) < 32768 ? 3 : 4] = $dl[$i];
                }
                $ins[] = $qv0;
            }
        }
        foreach ($this->_reset_fields as $opt) {
            $del[] = $opt->id;
        }
        if (!empty($del) && !$this->prow->is_new()) {
            $this->conf->qe("delete from PaperOption where paperId=? and optionId?a", $this->paperId, $del);
        }
        if (!empty($ins)) {
            $this->conf->qe("insert into PaperOption (paperId, optionId, value, data, dataOverflow) values ?v", $ins);
        }
    }

    private function _execute_conflicts() {
        if (empty($this->_conflict_ins)) {
            return;
        }
        // insert conflicts
        $auflags = CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR;
        $clears = 0;
        $qxa = [];
        foreach ($this->_conflict_ins as $ci) {
            $ci1 = $ci[1] & ~$ci[2];
            if ($ci1 !== 0) {
                $ci1x = "(PaperConflict.conflictType&~{$ci1})";
            } else {
                $ci1x = "PaperConflict.conflictType";
            }
            $clears |= $ci1;
            if (($ci[1] & Conflict::FM_PC) === Conflict::FM_PCTYPE) {
                $ci1a = $ci[1] & ~$ci[2] & $auflags;
                $ci2a = $ci[2] & $auflags;
                if ($ci1a !== 0) {
                    $ci1ax = "(PaperConflict.conflictType&~{$ci1a})";
                } else {
                    $ci1ax = "PaperConflict.conflictType";
                }
                $k = "if(PaperConflict.conflictType&1,({$ci1ax}|{$ci2a}),({$ci1x}|{$ci[2]}))";
            } else {
                $k = "({$ci1x}|?U(conflictType))";
            }
            $qxa[$k][] = [$this->paperId, $ci[0], $ci[2]];
        }
        $cfltf = Dbl::make_multi_query_stager($this->conf->dblink, Dbl::F_ERROR);
        foreach ($qxa as $k => $qv) {
            $cfltf("insert into PaperConflict (paperId,contactId,conflictType) values ?v ?U on duplicate key update conflictType={$k}", $qv);
        }
        if ($clears !== 0) {
            $cfltf("delete from PaperConflict where paperId=? and conflictType=0", $this->paperId);
        }
        $cfltf(null);
    }

    private function _execute_author_changes() {
        if (empty($this->_author_change_cids)) {
            return;
        }
        // enable placeholder users that are now contacts;
        // update author records in contactdb
        $this->conf->prefetch_users_by_id($this->_author_change_cids);
        $us = [];
        foreach ($this->_author_change_cids as $uid) {
            $u = $this->conf->user_by_id($uid);
            if ($u === null) {
                continue;
            }
            $us[] = $u;
            $ncv = self::new_conflict_value($this->_conflict_values[$u->contactId]);
            if ($u->is_placeholder() && $ncv >= CONFLICT_AUTHOR) {
                if ($this->disable_users) {
                    $u->set_prop("cflags", $u->cflags | Contact::CF_UDISABLED);
                }
                if ($ncv >= CONFLICT_CONTACTAUTHOR
                    || (($cdbu = $u->cdb_user()) && !$cdbu->is_placeholder())) {
                    $u->set_prop("cflags", $u->cflags & ~Contact::CF_PLACEHOLDER);
                }
                if ($u->prop_changed()) {
                    $u->save_prop();
                    $u->log_create($this->user);
                    $this->_created_contacts[] = $u;
                }
            }
            $this->conf->prefetch_cdb_user_by_email($u->email);
        }
        foreach ($us as $u) {
            $u->update_cdb_roles();
        }
    }

    private function _execute_documents() {
        if (empty($this->_docs)) {
            return;
        }
        foreach ($this->_docs as $doc) {
            if ($doc->paperId === 0 || $doc->paperId === -1) {
                $doc->set_prop("paperId", $this->paperId);
            }
            if (!$doc->prefer_inactive()) {
                $doc->set_prop("inactive", 0);
            }
            $baseov = $this->prow->base_option($doc->documentType);
            if (!in_array($doc->paperStorageId, $baseov->value_list())
                && ($doc->timeReferenced ?? $doc->timestamp) < $this->prow->timeModified) {
                $doc->set_prop("timeReferenced", $this->prow->timeModified);
            }
            $doc->save_prop();
        }
    }

    private function _postexecute_notify() {
        $need_docinval = $this->_documents_changed && !$this->prow->is_new();
        $need_mail = [];
        if ($this->notify && $this->_created_contacts) {
            foreach ($this->_created_contacts as $u) {
                if ($u->password_unset()
                    && !$u->activity_at
                    && !$u->isPC
                    && !$u->is_dormant()) {
                    $need_mail[] = $u;
                }
            }
        }

        if (!$need_docinval && !$need_mail) {
            return;
        }

        $prow = $this->conf->paper_by_id($this->paperId, null, ["options" => true]);
        if ($need_docinval) {
            $prow->mark_inactive_documents();
        }
        if ($need_mail) {
            $rest = ["prow" => $prow];
            if (($this->_save_status & self::SSF_ADMIN_UPDATE) !== 0) {
                $rest["adminupdate"] = true;
            }
            foreach ($need_mail as $u) {
                $u->prepare_mail("@newaccount.paper", $rest)->send();
            }
        }
    }

    /** @return bool */
    function execute_save() {
        // refuse to save if not prepared
        if (($this->_save_status & (self::SSF_PREPARED | self::SSF_SAVED | self::SSF_ABORTED)) !== self::SSF_PREPARED) {
            throw new ErrorException("execute_save called inappropriately");
        }
        assert($this->paperId === null);
        $this->_save_status |= self::SSF_SAVED;

        // call back to fields that need a second store pass
        // (this stage must not error)
        foreach ($this->_resave_fields ?? [] as $opt) {
            $opt->value_save($this->prow->option($opt), $this);
        }

        // update timeModified if submission fields or status fields have changed
        if ($this->prow->user_prop_changed() || !empty($this->_fdiffs)) {
            $modified_at = max(Conf::$now, $this->prow->timeModified + 1);
            $this->prow->set_prop("timeModified", $modified_at);
        }

        if ($this->prow->prop_changed()) {
            if ($this->prow->prop_changed("paperStorageId")
                || $this->prow->prop_changed("finalPaperStorageId")) {
                $this->_update_joindoc();
            }
            if (!$this->_execute_update()) {
                return false;
            }
        } else {
            assert(!$this->prow->is_new());
            $this->paperId = $this->prow->paperId;
        }
        assert($this->paperId !== null);

        $this->_execute_tags();
        $this->_execute_topics();
        $this->_execute_options();
        $this->_execute_conflicts();
        $this->_execute_author_changes();
        $this->_execute_documents();
        $this->_execute_tag_assignments();

        // maybe update `papersub` and `paperacc` settings
        $was_submitted = $this->prow->base_prop("timeWithdrawn") <= 0
            && $this->prow->base_prop("timeSubmitted") > 0;
        if ($this->_paper_submitted !== $was_submitted) {
            $this->conf->update_papersub_setting($this->_paper_submitted ? 1 : -1);
        }
        $was_accepted = $was_submitted && $this->prow->base_prop("outcome") > 0;
        $paper_accepted = $this->_paper_submitted && $this->prow->outcome > 0;
        if ($was_accepted !== $paper_accepted) {
            $this->conf->update_paperacc_setting($paper_accepted ? 1 : -1);
        }

        // track submit-type flags
        if ($this->_paper_submitted) {
            $this->_save_status |= self::SSF_SUBMIT;
            if (!$was_submitted) {
                $this->_save_status |= self::SSF_NEWSUBMIT;
            }
        }
        if ($this->prow->timeFinalSubmitted > 0) {
            $this->_save_status |= self::SSF_FINALSUBMIT;
        }
        if ($this->prow->timeWithdrawn > 0
            && $this->prow->base_prop("timeWithdrawn") <= 0) {
            $this->_save_status |= self::SSF_WITHDRAWN;
        }

        // correct ADMIN_UPDATE for new papers: if administrator created the
        // paper and is not an author or contact, it's an admin update
        if (($this->_save_status & (self::SSF_NEW | self::SSF_ADMIN_UPDATE)) === self::SSF_NEW
            && $this->user->allow_manage($this->prow)) {
            $cv = $this->_conflict_values[$this->user->contactId] ?? null;
            if ((self::new_conflict_value($cv) & (CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR)) === 0) {
                $this->_save_status |= self::SSF_ADMIN_UPDATE;
            }
        }

        // update automatic tags
        $this->conf->update_automatic_tags($this->paperId, SearchTerm::ABOUT_PAPER);

        // after tags set, update document inactivity and send mail to
        // newly created users
        $this->_postexecute_notify();

        // The caller should not use `$this->prow` any more, but in case they
        // do (e.g. in old tests), invalidate it now when it's convenient
        // to do so. XXX It would be useful to keep `$this->prow` around...
        $this->prow->commit_prop();
        $this->prow->remove_option_overrides();
        $this->prow->invalidate_options();
        $this->prow->invalidate_conflicts();
        $this->prow->invalidate_documents();

        // save new title and clear out memory
        $this->title = $this->prow->title();
        $this->prow = null;
        $this->_docs = $this->_importer = null;
        return true;
    }

    /** Return true if this status's user administers the submission being saved,
     * as resolved by `prepare_save_*`. Meaningful after preparation and until
     * `execute_save()` completes; false when no paper has been resolved.
     * @return bool */
    function can_user_manage() {
        return $this->prow && $this->user->can_manage($this->prow);
    }

    /** @return PaperInfo */
    function saved_prow() {
        assert(($this->_save_status & self::SSF_SAVED) !== 0);
        if (!$this->saved_prow) {
            $this->saved_prow = $this->conf->paper_by_id($this->paperId, $this->user, ["topics" => true, "options" => true]);
            if (($this->_save_status & self::SSF_NEW) !== 0) {
                $this->saved_prow->set_is_new(true);
            }
        }
        return $this->saved_prow;
    }

    function log_save_activity($via = null) {
        // log message
        assert(($this->_save_status & self::SSF_SAVED) !== 0);
        $actions = [];
        if (($this->_save_status & self::SSF_NEW) !== 0) {
            $actions[] = "started";
        }
        if (($this->_save_status & self::SSF_NEWSUBMIT) !== 0) {
            $actions[] = "submitted";
        } else if (($this->_save_status & self::SSF_NEW) === 0
                   && !empty($this->_fdiffs)) {
            $actions[] = "edited";
        }
        if (($this->_save_status & self::SSF_WITHDRAWN) !== 0) {
            $actions[] = "withdrawn";
        }
        if (empty($actions)) {
            $actions[] = "saved";
        }
        $logtext = "Paper " . join(", ", $actions);
        if (($this->_save_status & self::SSF_FINAL_PHASE) !== 0) {
            $logtext .= " final";
            $subbit = self::SSF_FINALSUBMIT;
        } else {
            $subbit = self::SSF_SUBMIT;
        }
        if (($this->_save_status & $subbit) === 0) {
            $logtext .= " draft";
        }
        if ($via) {
            $logtext .= " " . trim($via);
        }
        if (!empty($this->_fdiffs) || !empty($this->_xdiffs)) {
            $logtext .= ": " . join(", ", $this->change_list());
        }
        $this->user->log_activity($logtext, $this->paperId);
    }

    /** @param object $pj
     * @return int|false */
    function save_paper_json($pj) {
        if (!$this->prepare_save_paper_json($pj)) {
            return false;
        }
        $this->execute_save();
        return $this->paperId;
    }

    /** @param ?PaperInfo $prow
     * @return int|false */
    function save_paper_web(Qrequest $qreq, $prow) {
        if (!$this->prepare_save_paper_web($qreq, $prow)) {
            return false;
        }
        $this->execute_save();
        return $this->paperId;
    }

    /** @return list<PaperOption> */
    function strip_unchanged_fields_qreq(Qrequest $qreq, PaperInfo $prow) {
        $fcs = (new FieldChangeSet)->mark_unchanged($qreq["status:unchanged"])
            ->mark_changed($qreq["status:changed"])
            ->mark_synonym("pc_conflicts", "pcconf"); /* XXX special case */
        $fl = [];
        foreach ($prow->form_fields() as $o) {
            if ($o->is_final() && $qreq["status:phase"] !== "final") {
                continue;
            }
            // if option appears completely unchanged from save time, reset
            $chs = $fcs->test($o->formid);
            if ($chs === FieldChangeSet::UNCHANGED) {
                unset($qreq["has_{$o->formid}"], $qreq[$o->formid]);
                $fl[] = $o;
            } else if (($chs & FieldChangeSet::UNCHANGED) !== 0) {
                $o->strip_unchanged_qreq($prow, $qreq, $fcs);
            }
        }
        return $fl;
    }

    /** @return list<PaperOption> */
    function changed_fields_qreq(Qrequest $qreq, PaperInfo $prow) {
        $fl = [];
        foreach ($prow->form_fields() as $o) {
            if ($this->has_change_at($o)
                && (isset($qreq["has_{$o->formid}"]) || isset($qreq[$o->formid]))
                && (!$o->is_final() || $qreq["status:phase"] === "final")) {
                $fl[] = $o;
            }
        }
        return $fl;
    }

    /** @param int $t
     * @param string $future_msg
     * @param string $past_msg
     * @return string */
    private function time_note($t, $future_msg, $past_msg) {
        if ($t <= 0) {
            return "";
        }
        $msg = $t < Conf::$now ? $past_msg : $future_msg;
        if ($msg !== "") {
            $msg = $this->conf->_($msg, $this->conf->unparse_time_with_local_span($t));
        }
        if ($msg !== "" && $t < Conf::$now) {
            $msg = "<5><strong>" . Ftext::as(5, $msg) . "</strong>";
        }
        return $msg;
    }

    /** @return MessageItem */
    function save_notes_message() {
        // no complex message if save failed
        if ($this->has_error()) {
            return MessageItem::plain("");
        }

        // final version
        $prow = $this->saved_prow();
        $n = [];
        if ($prow->phase() === PaperInfo::PHASE_FINAL) {
            if (($this->_save_status & self::SSF_FINALSUBMIT) === 0) {
                $n[] = $this->conf->_("<0>The final version has not yet been submitted.");
            }
            $n[] = $this->time_note($this->conf->setting("final_soft") ?? 0,
                "<5>You have until {} to make further changes.",
                "<5>The deadline for submitting final versions was {}.");
            return MessageItem::plain(Ftext::join_nonempty(" ", $n));
        }

        // submission
        $sr = $prow->submission_round();
        if (($this->_save_status & self::SSF_SUBMIT) !== 0) {
            $n[] = $this->conf->_("<0>The {submission} is ready for review.");
            if (!$sr->freeze) {
                $n[] = $this->time_note($sr->submit,
                    "<5>You have until {} to make further changes.",
                    "");
            }
            return MessageItem::success(Ftext::join_nonempty(" ", $n));
        }

        // draft
        if ($sr->freeze) {
            $n[] = $this->conf->_("<0>This {submission} has not yet been completed.");
        } else if (($missing = PaperTable::missing_required_fields($prow))) {
            $n[] = $this->conf->_("<5>This {submission} is not ready for review. Required fields {:list} are incomplete.", PaperTable::field_title_links($missing, "missing_title"));
        } else {
            $first = $this->conf->_("<5>This {submission} is marked as not ready for review.");
            $n[] = "<5><strong>" . Ftext::as(5, $first) . "</strong>";
        }
        $n[] = $this->time_note($sr->submit,
            "<5>You have until {} to make further changes.",
            "<5>The deadline for updating {submissions} was {}.");
        $n[] = $this->time_note($sr->submit,
            "<5>{Submissions} incomplete as of {} will not be evaluated.",
            "");
        return MessageItem::urgent_note(Ftext::join_nonempty(" ", $n));
    }

    /** @param ?MessageItem $notes_mi */
    function notify_followers($notes_mi = null) {
        assert(($this->_save_status & self::SSF_SAVED) !== 0);
        if (!$this->notify) {
            return;
        }
        if ($this->notify_authors && $this->_has_author_change()) {
            $this->_notify_authors($notes_mi ?? $this->save_notes_message());
        }
        $this->_notify_others();
    }

    /** Return true if this save changed something authors are told about.
     * Tag changes are not reported to authors.
     * @return bool */
    private function _has_author_change() {
        return !empty($this->_fdiffs)
            || !empty(array_diff($this->_xdiffs, ["tags"]))
            || ($this->_save_status & self::SSF_NEW) !== 0;
    }

    private function _notify_authors($notes_mi) {
        $options = [];
        if (($this->_save_status & self::SSF_ADMIN_UPDATE) !== 0) {
            $options["confirm_message_for"] = $this->user;
            $options["adminupdate"] = true;
        }
        if (($this->notify_reason ?? "") !== "") {
            $options["reason"] = $this->notify_reason;
        }
        if ($notes_mi->message !== "") {
            $options["notes"] = Ftext::as(0, $notes_mi->message);
        }
        if (($this->_save_status & self::SSF_NEW) === 0) {
            $chf = array_map(function ($f) { return $f->edit_title(); }, $this->changed_fields());
            if (!empty($chf)) {
                $options["change"] = $this->conf->_("{:list} were changed.", $chf);
            }
        }
        // confirmation message
        if (($this->_save_status & self::SSF_FINAL_PHASE) !== 0) {
            $template = "@submitfinalpaper";
        } else if (($this->_save_status & self::SSF_NEWSUBMIT) !== 0) {
            $template = "@submitpaper";
        } else if (($this->_save_status & self::SSF_NEW) !== 0) {
            $template = "@registerpaper";
        } else {
            $template = "@updatepaper";
        }
        HotCRPMailer::send_contacts($template, $this->saved_prow(), $options);
    }

    private function _notify_others() {
        $flags = 0;
        $template = null;
        if (($this->_save_status & self::SSF_FINALSUBMIT) !== 0) {
            $flags = Contact::WATCH_FINAL_UPDATE_ALL;
            $template = "@finalsubmitnotify";
        } else {
            if (($this->_save_status & self::SSF_NEW) !== 0) {
                $flags |= Contact::WATCH_PAPER_REGISTER_ALL;
                $template = "@registernotify";
            }
            if (($this->_save_status & self::SSF_NEWSUBMIT) !== 0) {
                $flags |= Contact::WATCH_PAPER_NEWSUBMIT_ALL;
                $template = "@newsubmitnotify";
            }
        }
        if ($flags === 0 || $template === null) {
            return;
        }
        $prow = $this->saved_prow();
        $options = ["prow" => $prow];
        if (($this->_save_status & self::SSF_ADMIN_UPDATE) !== 0) {
            $options["adminupdate"] = true;
        }
        if (($this->notify_reason ?? "") !== "") {
            $options["reason"] = $this->notify_reason;
        }
        $final = ($flags === Contact::WATCH_FINAL_UPDATE_ALL);
        foreach ($prow->generic_followers([], "(defaultWatch&{$flags})!=0 and roles!=0 and (roles&" . Contact::ROLE_PCLIKE . ")!=0") as $u) {
            if ($u->contactId !== $this->user->contactId
                && ($final ? $u->following_final_update($prow) : $u->following_submission($prow))) {
                HotCRPMailer::send_to($u, $template, $options);
            }
        }
    }

    /** @return int */
    function save_status() {
        return $this->_save_status;
    }

    /** @return bool */
    function save_status_prepared() {
        return ($this->_save_status & self::SSF_PREPARED) !== 0;
    }

    /** @return ?int */
    function saved_pid() {
        if (($this->_save_status & self::SSF_SAVED) !== 0) {
            return $this->paperId;
        } else if ($this->prow
                   && $this->prow->paperId !== 0
                   && (!$this->prow->is_new() || $this->user->privChair)) {
            return $this->prow->paperId;
        }
        return null;
    }
}
