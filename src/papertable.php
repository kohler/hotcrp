<?php
// papertable.php -- HotCRP helper class for producing paper tables
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class PaperTable {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $user;
    /** @var Qrequest
     * @readonly */
    public $qreq;
    /** @var PaperInfo
     * @readonly */
    public $prow;
    /** @var 'p'|'edit'|'re'|'assign'
     * @readonly */
    public $mode;
    /** @var bool
     * @readonly */
    private $allow_admin;
    /** @var bool
     * @readonly */
    private $admin;
    /** @var bool
     * @readonly */
    private $allow_edit_final;
    /** @var bool
     * @readonly */
    private $can_view_reviews;

    /** @var ?ReviewInfo */
    public $rrow;
    /** @var list<ReviewInfo> */
    private $all_rrows = [];
    /** @var list<ReviewInfo> */
    private $viewable_rrows = [];
    /** @var array<int,CommentInfo> */
    private $crows;
    /** @var array<int,CommentInfo> */
    private $mycrows;
    /** @var ?ReviewInfo */
    public $editrrow;
    /** @var bool */
    private $prefer_approvable = false;
    /** @var bool */
    private $allreviewslink;
    /** @var int */
    private $need_rc_mode = 0;

    /** @var 0|1|2
     * @readonly */
    private $edit_mode = 0;
    /** @var bool */
    private $useRequest;
    /** @var ?PaperStatus */
    private $edit_status;
    /** @var bool */
    public $settings_mode = false;

    /** @var ?list<MessageItem> */
    private $pre_status_feedback;
    /** @var int */
    private $npapstrip = 0;
    /** @var ?string */
    private $_psid;
    /** @var int */
    private $_ntagps = 0;
    /** @var bool */
    private $allow_folds;
    /** @var bool */
    private $unfold_all = false;
    /** @var ?ReviewValues */
    private $review_values;
    /** @var array<string,TextPregexes> */
    private $matchPreg;
    /** @var array<int,bool> */
    private $foldmap;
    /** @var array<string,bool> */
    private $_allow_collapse;
    /** @var null|-1|0|1 */
    private $_ready_state;
    /** @var ?array */
    private $_ready_condition;
    /** @var ?TagMessageReport */
    private $_tagreport;

    /** @var ?CheckFormat */
    public $cf;
    /** @var bool */
    private $quit = false;
    /** @var bool */
    private $_page_callable = false;

    /** Construct a paper table for `$prow`, viewed by `$qreq`’s user. */
    function __construct(Qrequest $qreq, PaperInfo $prow) {
        $user = $qreq->user();
        assert($user !== null);
        $this->conf = $user->conf;
        $this->user = $user;
        $this->qreq = $qreq;
        $this->prow = $prow;
        $this->allow_admin = $user->allow_admin($this->prow);
        $this->admin = $user->is_admin($this->prow);
        $this->allow_edit_final = $user->can_edit_paper($this->prow)
            && $this->prow->viewable_phase($user) === PaperInfo::PHASE_FINAL;

        if (!$this->prow->paperId) {
            $this->can_view_reviews = false;
            $this->mode = "edit";
            return;
        }

        $this->can_view_reviews = $user->can_view_submitted_review($prow)
            || $prow->has_active_reviewer($user);

        // enumerate allowed modes
        $page = $qreq->page();
        if ($page === "review" && $this->allow_review()) {
            $this->mode = "re";
        } else if ($page === "paper"
                   && $this->paper_page_prefers_edit_mode()) {
            $this->mode = "edit";
        } else {
            $this->mode = "p";
        }
        if ($page === "assign") {
            $this->mode = "assign";
        } else {
            $m = $this->qreq->m ?? $this->qreq->mode;
            if (($m === "edit" || $m === "pe")
                && $page === "paper"
                && ($this->allow_admin || $this->allow_edit())) {
                $this->mode = "edit";
            } else if (($m === "re" || $m === "rea")
                       && $page === "review"
                       && $this->allow_review()) {
                $this->mode = "re";
                $this->prefer_approvable = $m === "rea";
            } else if ($m === "view" || $m === "r" || $m === "main") {
                $this->mode = "p";
            }
        }
    }

    /** @return bool */
    private function allow_edit() {
        return $this->admin || $this->prow->has_author($this->user);
    }

    /** @return bool */
    private function allow_review() {
        return $this->user->can_edit_some_review($this->prow);
    }

    /** @return bool */
    private function allow_assign() {
        return $this->admin || $this->user->can_request_review($this->prow, null, true);
    }

    /** @return bool */
    function paper_page_prefers_edit_mode() {
        return $this->prow->paperId === 0
            || ($this->prow->has_author($this->user)
                && $this->prow->submission_round()->time_submit(true));
    }

    /** @param ?PaperTable $paperTable
     * @param Qrequest $qreq
     * @param bool $error */
    static function print_header($paperTable, $qreq, $error = false) {
        $conf = $paperTable ? $paperTable->conf : $qreq->conf();
        $prow = $paperTable ? $paperTable->prow : null;
        $format = 0;

        $t = '<div id="h-page" class="header-page-submission"><h1 id="h-title" class="paptitle';

        if (!$paperTable) {
            if (($pid = (string) $qreq->paperId) !== "" && ctype_digit($pid)) {
                $title = "<span class=\"pnum pnum-sp\">#{$pid}</span> Not found";
            } else {
                $title = $conf->_c5("paper_edit", "<0>{Submission} not found");
            }
            $t .= '">' . $title;
        } else if (!$prow->paperId) {
            $sr = $prow->submission_round();
            $title = $conf->_c5("paper_edit", "<0>New {sclass} {submission}", new FmtArg("sclass", $sr->label, 0));
            $t .= '">' . $title;
        } else {
            $paperTable->initialize_list();
            $title = "#" . $prow->paperId;
            $viewable_tags = $prow->viewable_tags($paperTable->user);
            if ($viewable_tags || $paperTable->user->can_view_tags($prow)) {
                $t .= ' js-tag-classes';
                if (($color = $prow->conf->tags()->color_classes($viewable_tags)))
                    $t .= ' ' . $color;
            }
            $t .= '"><a class="noq ulh" href="' . Ht::escape_attr($prow->hoturl([]))
                . '"><span class="taghl"><span class="pnum pnum-sp">' . $title . '</span> ';

            $highlight_text = null;
            $title_matches = 0;
            if ($paperTable->matchPreg
                && ($highlight = $paperTable->matchPreg["ti"] ?? null)) {
                $highlight_text = Text::highlight($prow->title, $highlight, $title_matches);
            }

            if (!$title_matches && ($format = $prow->title_format())) {
                $t .= '<span class="ptitle need-format" data-format="' . $format . '">';
            } else {
                $t .= '<span class="ptitle">';
            }
            if ($highlight_text) {
                $t .= $highlight_text;
            } else if ($prow->title === "") {
                $t .= "[No title]";
            } else {
                $t .= htmlspecialchars($prow->title);
            }

            $t .= '</span></span></a>';
            if ($viewable_tags) {
                $t .= $prow->decoration_html($paperTable->user, $viewable_tags, "");
            }
        }

        $t .= '</h1></div>';
        if ($paperTable && $prow->paperId) {
            $t .= $paperTable->_mode_nav();
        }

        $amode = $qreq->page();
        assert(in_array($amode, ["paper", "review", "assign"], true));
        if ($qreq->m === "edit"
            && (!$paperTable || $paperTable->mode === "edit")) {
            $amode = "edit";
        }

        if ($amode === "paper") {
            $id = "paper-view";
        } else if ($amode === "edit") {
            $id = "paper-edit";
        } else {
            $id = $amode;
        }

        $body_class = $error ? "body-error" : "paper";
        if ($paperTable
            && $prow->paperId
            && $paperTable->user->has_overridable_conflict($prow)
            && ($paperTable->user->overrides() & Contact::OVERRIDE_CONFLICT)) {
            $body_class .= " fold5o";
        } else {
            $body_class .= " fold5c";
        }

        $qreq->print_header($title, $id, [
            "action_bar" => "quicklinks:{$amode}" . ($prow && $prow->paperId ? ":{$prow->paperId}" : ""),
            "title_div" => $t,
            "body_class" => $body_class,
            "paperId" => $qreq->paperId,
            "save_messages" => !$error
        ]);
        if ($format) {
            echo Ht::unstash_script("hotcrp.render_text_page()");
        }
    }

    private function initialize_list() {
        assert(!$this->qreq->has_active_list());
        $list = $this->find_session_list();
        $this->qreq->set_active_list($list);

        $this->matchPreg = [];
        if (($list = $this->qreq->active_list())
            && $list->highlight
            && preg_match('/\Ap\/([^\/]*)\/([^\/]*)(?:\/|\z)/', $list->listid, $m)) {
            $ps = new PaperSearch($this->user, ["t" => $m[1], "q" => urldecode($m[2]), "tsoft" => true]);
            $this->matchPreg = $ps->field_highlighters();
        }
        if (empty($this->matchPreg)) {
            $this->matchPreg = null;
        }
    }

    /** @return ?SessionList */
    private function find_session_list() {
        $prow = $this->prow;
        if ($prow->paperId <= 0) {
            return null;
        }

        if (($list = SessionList::load_cookie($this->user, "p"))
            && $list->possibly_active($prow->paperId)) {
            return $list;
        }

        // look up list description
        $list = null;
        if (($listdesc = $this->qreq->ls)) {
            if (($opt = PaperSearch::unparse_listid($listdesc))) {
                /* XXX backward compat */
                error_log("{$this->conf->dbname}: unexpected ls={$listdesc}");
                $list = $this->try_list($opt, $prow);
            }
            if (!$list && preg_match('/\A(all|s):(.*)\z/s', $listdesc, $m)) {
                $list = $this->try_list(["t" => $m[1], "q" => $m[2]], $prow);
            }
            if (!$list && preg_match('/\A[a-z]+\z/', $listdesc)) {
                $list = $this->try_list(["t" => $listdesc], $prow);
            }
            if (!$list) {
                $list = $this->try_list(["q" => $listdesc], $prow);
            }
        }

        // default lists
        if (!$list) {
            $list = $this->try_list([], $prow);
        }
        if (!$list && $this->user->privChair) {
            $list = $this->try_list(["t" => "all"], $prow);
        }

        return $list;
    }

    /** @return ?SessionList */
    private function try_list($opt, $prow) {
        $srch = new PaperSearch($this->user, $opt);
        if (!$srch->test($prow)) {
            return null;
        }
        return $srch->session_list_object();
    }

    /** @param bool $useRequest
     * @suppress PhanAccessReadOnlyProperty */
    function set_edit_status(PaperStatus $status, $useRequest) {
        assert($this->mode === "edit" && !$this->edit_status);
        $this->edit_status = $status;
        if ($this->user->can_edit_paper($this->prow)) {
            $this->edit_mode = 2;
        } else if (($this->prow->has_author($this->user)
                    && $this->prow->paperId > 0)
                   || $this->admin) {
            $this->edit_mode = 1;
        } else {
            $this->edit_mode = 0;
        }
        $this->useRequest = $useRequest;
    }

    function set_review_values(?ReviewValues $rvalues = null) {
        $this->review_values = $rvalues;
    }

    /** @param MessageItem $mi */
    function add_pre_status_feedback($mi) {
        $this->pre_status_feedback[] = $mi;
    }

    /** @return bool */
    function can_view_reviews() {
        return $this->can_view_reviews;
    }

    /** @return bool */
    function has_editable_pc_conflicts() {
        $opt = $this->conf->option_by_id(PaperOption::PCCONFID);
        '@phan-var-force PCConflicts_PaperOption $opt';
        return $this->edit_mode === 2
            && $opt->test_visible($this->prow)
            && ($this->admin || $opt->test_editable($this->prow));
    }

    /** @param string $abstract
     * @return bool */
    private function abstract_foldable($abstract) {
        return strlen($abstract) > 190;
    }

    private function _print_foldpaper_div() {
        $require_folds = $this->mode === "re" || $this->mode === "assign";
        $this->allow_folds = $require_folds
            || ($this->mode === "p" && $this->can_view_reviews && !empty($this->all_rrows))
            || ($this->mode === "edit" && $this->edit_mode === 0);

        // check whether abstract & author collapsing allowed
        $vas = $this->user->view_authors_state($this->prow);
        $this->_allow_collapse = [
            "abstract" => false, "authors" => false, "anonau" => $vas === 1
        ];
        if ($this->allow_folds && !$this->unfold_all) {
            $abstract = $this->highlight($this->prow->abstract(), "ab", $match);
            if (!$match && $this->abstract_foldable($abstract)) {
                $this->_allow_collapse["abstract"] = true;
            }
            $matches = 0;
            if ($this->matchPreg) {
                $this->highlight($this->prow->authorInformation, "au", $matches);
            }
            if ($matches === 0 && $vas !== 0) {
                $this->_allow_collapse["authors"] = true;
            } else {
                $this->_allow_collapse["anonau"] = false;
            }
        }

        // other expansions
        foreach ($this->prow->page_fields() as $o) {
            if ($o->display() < PaperOption::DISP_TOP
                || $o->display() > PaperOption::DISP_REST
                || ($o->id > 0 && !$this->user->allow_view_option($this->prow, $o))) {
                continue;
            }
            if (($pg = $o->page_group()) !== null
                && !isset($this->_allow_collapse[$pg])) {
                $this->_allow_collapse[$pg] = true;
            }
            if ($o->page_expand
                && !isset($this->_allow_collapse[$o->formid])) {
                $this->_allow_collapse[$o->formid] = true;
            }
        }

        // what is folded?
        // 8: blind authors, 9="p": full authors
        $this->foldmap = [
            8 => $this->_allow_collapse["anonau"] ?? false,
            9 => $this->_allow_collapse["authors"] ?? false
        ];
        $foldstorage = [9 => "p.p"];

        // collect folders
        $folders = [];
        if ($this->_allow_collapse["anonau"] ?? false) {
            $folders[] = "fold8c";
        }
        if ($this->allow_folds) {
            $folders[] = "fold9c";
        }
        echo '<div id="foldpaper" class="', join(" ", $folders);
        if ($require_folds) {
            echo '">';
        } else {
            echo empty($folders) ? "" : " ",
                'need-fold-storage" data-fold-storage="',
                Ht::escape_attr(json_encode_browser($foldstorage)), '">';
            Ht::stash_script("hotcrp.fold_storage()");
        }
    }

    /** @param string $field
     * @return int */
    private function status_at($field) {
        return $this->edit_status ? $this->edit_status->status_at($field) : 0;
    }
    /** @param string $field
     * @return int */
    private function adjusted_status_at($field) {
        $ps = $this->edit_status ? $this->edit_status->status_at($field) : 0;
        return $ps === MessageSet::URGENT_NOTE ? $ps : max($ps, 0);
    }
    /** @param MessageItem $mi
     * @return MessageItem */
    function append_item($mi) {
        $this->edit_status = $this->edit_status ?? new MessageSet;
        return $this->edit_status->append_item($mi);
    }
    /** @param string $field
     * @return bool */
    function has_problem_at($field) {
        return $this->edit_status && $this->edit_status->has_problem_at($field);
    }
    /** @param string $field
     * @return string */
    function has_error_class($field) {
        return $this->has_problem_at($field) ? " has-error" : "";
    }
    /** @param string $field
     * @return string */
    function control_class($field, $rest = "", $prefix = "has-") {
        return MessageSet::status_class($this->adjusted_status_at($field), $rest, $prefix);
    }
    /** @param list<string> $fields
     * @return string */
    function max_control_class($fields, $rest = "", $prefix = "has-") {
        $psm = 0;
        if ($this->edit_status) {
            foreach ($fields as $field) {
                $psm = MessageSet::combine_status($psm, $this->adjusted_status_at($field));
            }
        }
        return MessageSet::status_class($psm, $rest, $prefix);
    }

    /** @param ?string $heading
     * @return void */
    function print_editable_option_papt(PaperOption $opt, $heading = null, $rest = []) {
        $fieldset = $rest["fieldset"] ?? false;
        $input = $rest["input"] ?? true;
        if (!isset($rest["for"])) {
            $for = $opt->readable_formid();
        } else {
            $for = $rest["for"] ?? false;
        }
        $required = $rest["required"] ?? $opt->required > 0;
        $hide_required = $rest["hide_required"] ?? !!$for;
        if ($fieldset) {
            $fsname = $fieldset === true ? $opt->formid : $fieldset;
            echo "<fieldset name=\"{$fsname}\" class=\"s-sf";
        } else {
            echo "<div class=\"s-sf";
        }
        if ($opt->has_complex_exists_condition()
            && !$this->settings_mode
            && $input) {
            echo " has-edit-condition\" data-edit-condition=\"", Ht::escape_attr(json_encode_browser($opt->exists_script_expression($this->prow)));
        }
        foreach ($rest as $key => $value) {
            if (str_starts_with($key, "data-"))
                echo "\" {$key}=\"", Ht::escape_attr($value);
        }
        // Group fields have no single control to carry ARIA, so the fieldset
        // takes it. `aria-required` is undefined on role=group, so a required
        // radio group must be exposed as a radiogroup for it to mean anything.
        $xattr = "";
        if ($fieldset) {
            $xattr = " aria-describedby=\"sf-{$opt->formid}:d\"";
            if (($rest["role"] ?? null) === "radiogroup") {
                $xattr .= " role=\"radiogroup\"";
                if ($required) {
                    $xattr .= " aria-required=\"true\"";
                    $hide_required = true;
                }
            }
            if ($this->edit_status
                && $this->edit_status->has_error_under($opt->formid, ":")) {
                $xattr .= " aria-invalid=\"true\"";
            }
        }
        if ((!$opt->test_exists($this->prow) && !$this->settings_mode)
            || ($rest["hidden"] ?? false)) {
            echo "\"{$xattr} hidden>";
        } else {
            echo "\"{$xattr}>";
        }
        echo $fieldset ? "<legend>" : "",
            "<h3 class=\"", $this->control_class($opt->formid, "s-sf-title");
        if ($for === "checkbox") {
            echo " checki";
        }
        if (($tclass = $rest["tclass"] ?? false)) {
            echo " ", ltrim($tclass);
        }
        if (($id = $rest["id"] ?? false)) {
            echo '" id="' . $id;
        }
        echo '">';
        $heading = $heading ?? $this->edit_title_html($opt);
        if ($required) {
            $heading .= ' <span class="required-mark need-tooltip" data-tooltip="Field required"'
                . ($hide_required ? ' aria-hidden="true"' : ' aria-label="(required)"')
                . '>*</span>';
        }
        if ($for) {
            echo Ht::label($heading, $for === "checkbox" ? null : $for, ["class" => "field-title"]);
        } else {
            echo "<span class=\"field-title\">{$heading}</span>";
        }
        $vis = $opt->visibility();
        if ($vis === PaperOption::VIS_ADMIN) {
            echo '<div class="field-visibility">(hidden from reviewers)</div>';
        } else if ($this->settings_mode && $opt->id > 0) {
            if ($vis === PaperOption::VIS_AUTHOR) {
                echo '<div class="field-visibility">(hidden on anonymous submissions)</div>';
            } else if ($vis === PaperOption::VIS_REVIEW) {
                echo '<div class="field-visibility">(hidden until review)</div>';
            } else if ($vis === PaperOption::VIS_CONFLICT) {
                // XXX
            }
        }
        echo "</h3>";
        if ($fieldset) {
            echo "</legend>";
        }
        $this->print_field_description($opt);
        if (($this->edit_mode === 2 && !$input)
            || ($this->admin && !$opt->test_editable($this->prow))) {
            if ($input) {
                $ml = [MessageItem::marked_note("<0>Only administrators can edit this field.")];
            } else if ($opt->required <= 0
                       || $this->prow->option_present($opt)
                       || $this->prow->timeSubmitted > 0) {
                $ml = [MessageItem::marked_note("<0>This field is not currently editable.")];
            } else {
                $ml = [MessageItem::urgent_note("<0>This required field is not currently editable.")];
            }
            echo MessageSet::feedback_html($ml);
        }
        if ($input) {
            echo Ht::hidden("has_{$opt->formid}", 1);
        }
    }

    /** @param string $name
     * @param array<string,int|string> $extra
     * @return string */
    private function papt($name, $extra = []) {
        $fold = $extra["fold"] ?? false;

        // Papstrip captions are not document sections: each labels one control
        // (or a `section.pspcard` that is already a named landmark), so they
        // are spans, not headings.
        if (($extra["type"] ?? null) === "ps") {
            $divclass = "pst";
            $hdrclass = "psfn";
            $hdrtag = "span";
        } else {
            $divclass = "pavt";
            $hdrclass = "pavfn";
            $hdrtag = "h3";
        }

        $c = "<div class=\"{$divclass}";
        if (($extra["divclass"] ?? "") !== "") {
            $c .= " " . $extra["divclass"];
        }
        if ($fold) {
            $c .= " ui js-foldup";
        }
        $c .= "\"><{$hdrtag} class=\"{$hdrclass}";
        if (isset($extra["fnclass"])) {
            $c .= " " . $extra["fnclass"];
        }
        if ($divclass === "pst") {
            $c .= "\" id=\"" . self::ps_label_id($this->_psid);
        }
        $c .= '">';
        if ($fold) {
            $c .= '<button type="button" class="q ui js-foldup" aria-expanded="'
                . ($extra["open"] ?? false ? "true" : "false");
            if (($controls = $extra["aria-controls"] ?? null)) {
                $c .= "\" aria-controls=\"{$controls}";
            }
            if (($label = $extra["aria-label"] ?? null)) {
                $c .= "\" aria-label=\"{$label}";
            } else if (($title = $extra["foldtitle"] ?? null)) {
                $c .= "\" title=\"{$title}";
            }
            $c .= '">' . aria_expander()
                . ($fold === "xx" ? "</button>{$name}" : "{$name}</button>");
        } else {
            $c .= $name;
        }
        $c .= "</{$hdrtag}>";
        if (isset($extra["rest"])) {
            $c .= $extra["rest"];
        }
        $c .= "</div>";
        return $c;
    }

    /** @param string $text
     * @param string $pregname
     * @param int &$n
     * @return string */
    function highlight($text, $pregname, &$n = null) {
        if ($this->matchPreg && isset($this->matchPreg[$pregname])) {
            $text = Text::highlight($text, $this->matchPreg[$pregname], $n);
        } else {
            $text = htmlspecialchars($text);
            $n = 0;
        }
        return $text;
    }

    /** @param string $field
     * @return string
     * @deprecated */
    function messages_at($field) {
        return $this->edit_status ? $this->edit_status->feedback_html_at($field) : "";
    }

    /** @param string $field
     * @return iterable<MessageItem> */
    function message_list_at($field) {
        return $this->edit_status ? $this->edit_status->message_list_at($field) : [];
    }

    /** @param string|list<string>|Closure(MessageItem):bool $filter
     * @return iterable<MessageItem> */
    function message_list_for($filter) {
        return $this->edit_status ? $this->edit_status->message_list_for($filter) : [];
    }

    /** @param PaperOption $opt */
    function print_field_description($opt) {
        $ml = [...$this->message_list_at($opt->formid)];
        // Add a special message for time-limited fields. A condition with a
        // closing time is deadline-exempt, so that time is the field’s real
        // deadline.
        if ($opt->editable_condition()
            && ($ts = Time_SearchTerm::closing_time($opt->editable_term(), $this->prow)) !== null
            && $ts > Conf::$now
            && $ts !== $this->prow->submission_round()->resubmit) {
            $ml[] = MessageItem::warning_note($this->conf->_("<0>You can edit this field until {deadline:time}.", new FmtArg("deadline", $ts)));
        }
        echo '<div id="sf-', $opt->formid, ':d">',
            MessageSet::feedback_html($ml);
        $fr = new FieldRender(FieldRender::CFHTML);
        $opt->render_description($fr);
        if (!$fr->is_empty()) {
            echo $fr->value_html("field-d");
        }
        echo MessageSet::feedback_html($this->message_list_at($opt->formid . ":context")),
            '</div>';
    }

    /** @param PaperOption $opt
     * @return array<string,mixed> */
    function sf_aria($opt) {
        $js = ["aria-describedby" => "sf-{$opt->formid}:d"];
        if ($opt->required > 0) {
            $js["aria-required"] = "true";
        }
        if ($this->edit_status
            && $this->edit_status->has_error_under($opt->formid, ":")) {
            $js["aria-invalid"] = "true";
        }
        return $js;
    }

    /** @param PaperOption $opt
     * @return string */
    function edit_title_html($opt) {
        $t = $opt->edit_title();
        if (str_ends_with($t, ")")
            && preg_match('/\A([^()]* +)(\([^()]+\))\z/', $t, $m)) {
            return htmlspecialchars($m[1]) . '<span class="n">' . htmlspecialchars($m[2]) . '</span>';
        }
        return htmlspecialchars($t);
    }

    /** @param DocumentInfo $doc
     * @param array{notooltip?:bool} $options
     * @return string */
    static function pdf_stamps_html($doc, $options = null) {
        $tooltip = !$options || !($options["notooltip"] ?? null);
        $t = [];

        if (($time = $doc->timeReferenced ?? $doc->timestamp) > 0) {
            $t[] = ($tooltip ? '<span class="nb need-tooltip" aria-label="Upload time">' : '<span class="nb">')
                . '<svg class="licon licon-s" viewBox="0 0 96 96"><path d="M48 6a42 42 0 1 1 0 84 42 42 0 1 1 0-84zm0 10a32 32 0 1 0 0 64 32 32 0 1 0 0-64zM48 19A5 5 0 0 0 43 24V46c0 2.352.37 4.44 1.464 5.536l12 12c4.714 4.908 12-2.36 7-7L53 46V24A5 5 0 0 0 43 24z" /></svg>'
                . " " . $doc->conf->unparse_time($time) . "</span>";
        }

        $ha = new HashAnalysis($doc->sha1);
        if ($ha->complete()) {
            $h = $ha->text_data();
            $x = '<span class="nb checksum';
            if ($tooltip) {
                $x .= ' need-tooltip" aria-label="';
                if ($ha->algorithm() === "sha256")  {
                    $x .= "SHA-256 checksum";
                } else if ($ha->algorithm() === "sha1") {
                    $x .= "SHA-1 checksum";
                }
            }
            $x .= '"><svg class="licon licon-s" viewBox="0 0 48 48"><path d="M19 32l-8-8-7 7 14 14 26-26-6-6-19 19zM15 3V10H8v5h7v7h5v-7H27V10h-7V3h-5z" /></svg> '
                . '<span class="checksum-overflow">' . $h . '</span>'
                . '<span class="checksum-abbreviation">' . substr($h, 0, 8) . '</span></span>';
            $t[] = $x;
        }

        if (empty($t)) {
            return "";
        }
        return '<span class="hint">' . join(' <span class="barsep">·</span> ', $t) . "</span>";
    }

    /** @param PaperOption $o */
    function render_submission(FieldRender $fr, $o) {
        assert($this->edit_mode === 0 && $o->id === 0);
        $fr->title = false;
        $fr->value = "";
        $fr->value_format = 5;

        // conflicts
        if ($this->user->isPC
            && !$this->prow->has_conflict($this->user)
            && $this->mode !== "assign"
            && $this->mode !== "contact"
            && $this->prow->author_edit_state() > 0
            && $this->prow->phase() === PaperInfo::PHASE_REVIEW) {
            $fr->value .= Ht::msg('The authors still have ' . $this->conf->hotlink("time", "deadlines") . ' to make changes.', 1);
        }

        // download
        if (!$this->user->can_view_pdf($this->prow)) {
            return;
        }

        if (($doc = $this->prow->viewable_primary_document($this->user))) {
            $dtype = $doc->documentType;
            if (($stamps = self::pdf_stamps_html($doc))) {
                $stamps = '<span class="sep"></span>' . $stamps;
            }
            if ($dtype === DTYPE_FINAL) {
                $dhtml = $this->conf->option_by_id($dtype)->title_html();
            } else {
                $dhtml = $o->title_html(new FmtArg("draft", $this->prow->timeSubmitted == 0));
            }
            $s = $doc->link_html("<span class=\"pavfn\">{$dhtml}</span>", DocumentInfo::L_REQUIREFORMAT);
            $fr->value .= "<p class=\"pgsm\">{$s}{$stamps}</p>";
            if ($dtype === DTYPE_FINAL
                && $this->prow->paperStorageId > 1
                && $this->prow->paperStorageId !== $doc->paperStorageId
                && ($doc = $this->prow->document(DTYPE_SUBMISSION))) {
                $dname = $this->conf->option_by_id(DTYPE_SUBMISSION)->title_html(new FmtArg("version", "submission"));
                $s = $doc->link_html($dname, DocumentInfo::L_SMALL | DocumentInfo::L_NOSIZE);
                $fr->value .= "<p class=\"pgsm small\">{$s}</p>";
            }
        }
    }

    /** @param bool $checkbox
     * @return bool */
    private function is_ready($checkbox) {
        if ($this->prow->timeSubmitted > 0) {
            return true;
        } else if (!$checkbox || $this->prow->submission_round()->freeze) {
            return false;
        } else if (!$this->prow->paperId) {
            return true;
        } else if ($this->prow->paperStorageId > 1) {
            return false;
        }
        $subopt = $this->conf->option_by_id(DTYPE_SUBMISSION);
        return $subopt->test_exists($this->prow) && $subopt->test_required($this->prow);
    }

    /** @return -1|0|1 */
    private function ready_state() {
        if ($this->_ready_state !== null) {
            return $this->_ready_state;
        }
        if ($this->allow_edit_final) {
            return 0;
        }
        assert(($this->user->overrides() & Contact::OVERRIDE_EDIT_CONDITIONS) !== 0);
        $sexprs = [];
        foreach ($this->prow->form_fields() as $o) {
            if ($o->required <= 0
                || !$o->test_can_exist()) {
                continue;
            }
            $prc = $this->user->can_edit_option($this->prow, $o)
                ? $o->present_script_expression()
                : !!$this->prow->option_present($o);
            if ($prc === null) {
                continue;
            }
            $exc = $o->exists_script_expression($this->prow);
            if ($exc === null && $o->exists_condition() !== null) {
                // complex exists condition, cannot be scripted
                continue;
            }
            if ($exc !== null && $exc !== true) {
                $prc = Op_SearchTerm::combine_script_expressions("or", [
                    Op_SearchTerm::combine_script_expressions("not", [$exc]),
                    $prc
                ]);
            }
            $sexprs[] = $prc;
        }
        if (empty($sexprs)) {
            $this->_ready_state = 0;
        } else {
            $this->_ready_condition = Op_SearchTerm::combine_script_expressions("and", $sexprs);
            $this->_ready_state = $this->_ready_condition === false ? -1 : 1;
        }
        return $this->_ready_state;
    }

    private function print_editable_complete() {
        echo Ht::hidden("status:phase", $this->allow_edit_final ? "final" : "review"),
            Ht::hidden("status:if_unmodified_since", $this->prow->timeModified);
        if ($this->prow->timeWithdrawn > 0) {
            return;
        }
        if ($this->allow_edit_final
            || ($this->prow->timeSubmitted > 0
                && !$this->user->can_unsubmit_paper($this->prow))) {
            echo Ht::hidden("status:submit", 1);
            return;
        }

        $sr = $this->prow->submission_round();
        $checked = $this->is_ready(true);
        $autoready = $this->ready_state();
        $ready_open = $autoready <= 0 || $this->prow->paperStorageId > 1;
        $label_class = null;
        $label_hidden = false;
        if ($sr->freeze) {
            if (($sr->submit <= 0 || Conf::$now <= $sr->submit)
                && !$checked) {
                $label_class = "is-error";
            }
            $complete = "complete";
        } else {
            if (Conf::$now <= $sr->submit
                && $ready_open
                && !$checked) {
                $label_class = "is-error";
            }
            if (Conf::$now <= $sr->submit
                && !$ready_open) {
                $label_hidden = true;
            }
            $complete = "ready for review";
        }

        echo '<div class="ready-container mb-3"><label class="',
            Ht::add_tokens("checki mb-1", $label_class),
            '"', $label_hidden ? ' hidden' : '',
            '><span class="checkc">',
            Ht::checkbox("status:submit", 1, $checked && $ready_open, [
                "disabled" => $autoready < 0 || !$ready_open,
                "data-autoready" => $autoready > 0 && !$ready_open,
                "data-urgent" => Conf::$now <= $sr->submit
            ]),
            '</span><strong>',
            $this->conf->_5("<5>The {submission} is {$complete}"),
            '</strong></label>';

        // script.js depends on the HTML here.
        // First message: Required fields are missing.
        if ($autoready !== 0
            && $this->edit_mode > 1
            && ($t = $this->conf->_c("paper_edit", "<5>You must fill out all required fields to mark the {submission} as {$complete}."))) {
            echo '<p class="feedback ',
                (Conf::$now <= $sr->submit ? "is-urgent-note" : "is-note"),
                ' if-unready-required"',
                $ready_open ? ' hidden' : '',
                '>', Ftext::as(5, $t), '</p>';
        }
        // Second message: You can update this draft submission.
        $updatem = $submitm = $freezem = "";
        if ($sr->freeze) {
            $freezem = $this->conf->_c("paper_edit", "<5>Completed {submissions} are frozen and cannot be changed further.");
        }
        if (Conf::$now <= $sr->submit) {
            $updatem = $this->conf->_c("paper_edit", "<5>You can update this {submission} until {:expandedtime}.", $sr->submit);
            $submitm = $this->conf->_c("paper_edit", $sr->freeze ? "<0>Only completed {submissions} will be evaluated." : "<0>Only {submissions} marked ready for review will be evaluated.");
            echo '<p class="feedback is-urgent-note if-unready">',
                Ftext::as(5, Ftext::join_nonempty(" ", [$updatem, $submitm, $freezem])), '</p>';
        }
        // Third message: You can update this *complete* submission.
        if (Conf::$now <= $sr->resubmit
            && $this->prow->timeSubmitted > 0
            && $sr->submit !== $sr->resubmit) {
            $updatem = $this->conf->_c("paper_edit", "<5>You can update this {submission} until {:expandedtime}.", $sr->resubmit);
        }
        if ($this->prow->timeSubmitted > 0) { // DB version is submitted, so simplify messages
            $submitm = $freezem = "";
        }
        if ($updatem || $freezem) {
            echo '<p class="feedback is-note if-ready"',
                $checked ? "" : " hidden", '>',
                Ftext::as(5, Ftext::join_nonempty(" ", [$updatem, $submitm, $freezem])), '</p>';
        }

        echo Ht::hidden("has_status:submit", 1), "</div>\n";
    }

    /** @suppress PhanUndeclaredProperty -- hard_wordlimit/wordlimit exist */
    function render_abstract(FieldRender $fr, PaperValue $ov) {
        $fr->title = false;
        $fr->value_format = 5;
        $o = $ov->option;

        $text = (string) $ov->data();
        if (trim($text) === "") {
            if (!$o->test_required($this->prow)) {
                return;
            }
            $text = "[No abstract]";
        }
        $extra = [];
        if ($this->_allow_collapse["abstract"] ?? false) {
            $extra = ["fold" => "x", "aria-controls" => "s-abstract:body", "foldtitle" => "Toggle full abstract"];
        }
        $fr->value = '<div class="paperinfo-abstract"><div class="pg">'
            . $this->papt($o->title_html(), $extra)
            . '<div id="s-abstract:body" class="pavb no-fold abstract';
        list($ss, $ls) = FieldRender::split_wordlimit($text, $o->wordlimit, $o->hard_wordlimit);
        if ($ss !== "") {
            $ss = $this->highlight($ss, "ab", $match);
            $sformat = $match ? 5 : $this->prow->format_of($ss);
            $ls = $this->highlight($ls, "ab", $match);
            $lformat = $match ? 5 : $this->prow->format_of($ls);
            $fr->value .= '">' . FieldRender::render_overlong($ss, $sformat, $ls, $lformat);
        } else {
            $ls = $this->highlight($ls, "ab", $match);
            if (!$match && ($format = $this->prow->format_of($ls))) {
                $fr->value .= " need-format\" data-format=\"{$format}\">{$ls}";
            } else {
                $fr->value .= ' format0">' . Ht::format0_html($ls);
            }
        }
        $fr->value .= "</div></div></div>";
        if ($extra) {
            $fr->value .= '<div class="ifnx longtext-fader"></div>'
                . '<div class="ifnx longtext-expander"><button type="button" class="link ulh ui js-foldup" aria-expanded="false" aria-controls="s-abstract:body">[more]</button></div>'
                . Ht::unstash_script("hotcrp.render_text_page()");
        }
    }

    /** @param list<Author> $table
     * @param string $type
     * @param ?Contact $viewAs
     * @return string */
    private function authorData($table, $type, $viewAs = null) {
        if (empty($table)) {
            return "[No authors]";
        }

        $highpreg = $this->matchPreg["au"] ?? null;
        $names = [];
        if ($type === "last") {
            foreach ($table as $au) {
                $n = Text::nameo($au, NAME_P|NAME_I);
                $names[] = Text::highlight($n, $highpreg);
            }
            return join(", ", $names);
        }

        foreach ($table as $au) {
            $n = trim(Text::highlight("{$au->firstName} {$au->lastName}", $highpreg));
            if ($au->email !== "") {
                $s = Text::highlight($au->email, $highpreg);
                $ehtml = htmlspecialchars($au->email);
                $e = "&lt;<a href=\"mailto:{$ehtml}\" class=\"q\">{$s}</a>&gt;";
            } else {
                $e = "";
            }
            $t = ($n === "" ? $e : $n);
            if ($au->affiliation !== "") {
                $s = Text::highlight($au->affiliation, $highpreg);
                $t .= " <span class=\"auaff\">({$s})</span>";
            }
            if ($n !== "" && $e !== "") {
                $t .= " " . $e;
            }
            if ($au->email !== ""
                && $au->contactId
                && $viewAs !== null
                && $viewAs->email !== $au->email
                && $viewAs->privChair) {
                $t .= $this->qreq->actas_link_for($au, " ");
            }
            $names[] = '<li class="odname">' . $t . '</li>';
        }
        return "<ul class=\"x\">" . join("\n", $names) . "</ul>";
    }

    /** @param list<Author> $aulist
     * @param Contact $u
     * @return ?Author */
    private function _find_matching_author($aulist, $u) {
        // check exact email match
        foreach ($aulist as $au) {
            if (strcasecmp($au->email, $u->email) === 0)
                return $au;
        }
        // check name match
        if ($u->firstName === "" && $u->lastName === "") {
            return null;
        }
        $contact_n = $u->firstName . " " . $u->lastName;
        $contact_preg = str_replace("\\.", "\\S*", "{\\b" . preg_quote($u->firstName) . "\\b.*\\b" . preg_quote($u->lastName) . "\\b}i");
        foreach ($aulist as $au) {
            if ($au->email !== ""
                || ($au->firstName === "" && $au->lastName === "")) {
                continue;
            }
            $author_n = $au->firstName . " " . $au->lastName;
            $author_preg = str_replace("\\.", "\\S*", "{\\b" . preg_quote($au->firstName) . "\\b.*\\b" . preg_quote($au->lastName) . "\\b}i");
            if (preg_match($contact_preg, $author_n)
                || preg_match($author_preg, $contact_n)) {
                return $au;
            }
        }
        // no match
        return null;
    }

    /** @return array{list<Author>,list<Author>} */
    private function _analyze_authors() {
        // clean author information
        $aulist = $this->prow->author_list();
        if (empty($aulist)) {
            return [[], []];
        }

        // find contact author information, combine with author table
        // XXX fix this, it too aggressively combines information!!!!
        $contacts = [];
        foreach ($this->prow->contact_list() as $u) {
            if (($au = $this->_find_matching_author($aulist, $u))) {
                if ($au->email === "") {
                    $au->email = $u->email;
                }
                $au->contactId = $u->contactId;
            } else {
                $contacts[] = Author::make_user($u, Author::STATUS_NONAUTHOR);
            }
        }

        usort($contacts, $this->conf->user_comparator());
        return [$aulist, $contacts];
    }

    function render_authors(FieldRender $fr, PaperOption $o) {
        $fr->title = false;
        $fr->value_format = 5;

        $vas = $this->user->view_authors_state($this->prow);
        if ($vas === 0) {
            $fr->value = '<div class="pg">'
                . $this->papt($o->title_html())
                . '<div class="pavb"><i>Hidden</i></div>'
                . "</div>\n\n";
            return;
        }

        // clean author information
        list($aulist, $contacts) = $this->_analyze_authors();

        // "author" or "authors"?
        $auname = $o->title_html(new FmtArg("count", count($aulist)));
        if ($vas === 1) {
            $auname .= " <span class=\"n\">(deanonymized)</span>";
        } else if ($this->user->act_author_view($this->prow)) {
            // Tell authors whether they are blind.
            // Accepted papers are sometimes not blind.
            if ($this->prow->outcome_sign <= 0
                || !$this->user->can_view_decision($this->prow)
                || $this->conf->setting("seedec_hideau")) {
                $sb = $this->conf->submission_blindness();
                if ($sb === Conf::BLIND_ALWAYS
                    || ($sb === Conf::BLIND_OPTIONAL && $this->prow->blind)) {
                    $auname .= " <span class=\"n\">(anonymous)</span>";
                } else if ($sb === Conf::BLIND_UNTILREVIEW) {
                    $auname .= " <span class=\"n\">(anonymous until review)</span>";
                }
            }
        }

        // header with folding
        $fr->value = '<div class="pg">'
            . '<div class="'
            . $this->control_class("authors", "pavt ui js-aufoldup")
            . '"><h3 class="pavfn">';
        if ($vas === 1 || $this->allow_folds) {
            $fr->value .= '<button type="button" class="q ui js-aufoldup" title="Toggle author display">';
        }
        $collapse_anonau = $this->_allow_collapse["anonau"];
        // Since author cycling isn't a pure collapse/expand toggle, use
        // hidden screenreader text to advertise its meaning.
        if ($vas === 1 && $collapse_anonau) {
            $fr->value .= '<span class="fn8">' . $o->title_html()
                . '<span class="sr-only">, show authors</span></span><span class="fx8">';
        }
        if ($this->allow_folds) {
            $fr->value .= expander(null, 9);
        } else if ($vas === 1) {
            $fr->value .= expander(false);
        }
        $fr->value .= $auname;
        if ($this->allow_folds) {
            $fr->value .= '<span class="fn9 sr-only">, show affiliations</span>'
                . '<span class="fx9 sr-only">, hide '
                . ($vas === 1 && $collapse_anonau ? "authors" : "affiliations")
                . '</span>';
        }
        if ($vas === 1 && $collapse_anonau) {
            $fr->value .= '</span>';
        }
        if ($vas === 1 || $this->allow_folds) {
            $fr->value .= '</button>';
        }
        if ($this->admin) {
            $mailt = "s";
            if ($this->prow->timeSubmitted <= 0) {
                $mailt = "all";
            } else if ($this->prow->outcome !== 0 && $this->prow->can_author_view_decision()) {
                $dec = $this->prow->decision();
                if ($dec->category !== DecisionInfo::CAT_OTHER) {
                    $mailt = $dec->category & DecisionInfo::CAT_YES ? "dec:yes" : "dec:no";
                }
            }
            $fr->value .= ' ' . $this->conf->hotlink("✉️", "mail", ["t" => $mailt, "plimit" => 1, "q" => $this->prow->paperId], ["class" => "fx8 q"]);
        }
        $fr->value .= '</h3></div>';

        // contents
        $fr->value .= '<div class="pavb">';
        if ($vas === 1 && $collapse_anonau) {
            $fr->value .= '<button type="button" class="q fn8 ui js-aufoldup" title="Toggle author display" aria-label="Show hidden authors">'
                . '+&nbsp;<i>Hidden</i>'
                . '</button><div class="fx8">';
        }
        if ($this->allow_folds) {
            $fr->value .= '<div class="fn9">'
                . $this->authorData($aulist, "last", null)
                . ' <button type="button" class="link ui js-aufoldup" aria-label="Show author details">[details]</button>'
                . '</div><div class="fx9">';
        }
        $fr->value .= $this->authorData($aulist, "col", $this->user);
        if ($this->allow_folds) {
            $fr->value .= '</div>';
        }
        if ($vas === 1 && $collapse_anonau) {
            $fr->value .= '</div>';
        }
        $fr->value .= "</div></div>\n\n";

        // contacts
        if (!empty($contacts)
            && ($this->edit_mode > 0
                || $this->mode !== "edit"
                || $this->prow->timeSubmitted <= 0)) {
            $contacts_option = $this->conf->option_by_id(PaperOption::CONTACTSID);
            $fr->value .= '<div class="pg' . ($this->allow_folds ? " fx9" : "")
                . ($vas > 1 ? "" : " fx8") . '">'
                . $this->papt($contacts_option->title_html(new FmtArg("count", $contacts)))
                . '<div class="pavb">'
                . $this->authorData($contacts, "col", $this->user)
                . "</div></div>\n\n";
        }
    }

    /** @param PaperOption $o
     * @param FieldRender $fr */
    private function clean_render($o, $fr) {
        if ($fr->title === false) {
            assert($fr->value_format === 5);
            return;
        }

        if ($fr->title === null) {
            $fr->title = $o->title();
        }

        $fr->value = $fr->value_html();
        $fr->value_format = 5;

        if ($fr->title !== "" && $o->page_group() && !$fr->value_long) {
            $title = htmlspecialchars($fr->title);
            if ($fr->value === "") {
                $fr->value = "<h3 class=\"pavfn\">{$title}</h3>";
            } else if ($fr->value[0] === "<"
                       && preg_match('/\A((?:<(?:div|ul|ol|li).*?>)*)/', $fr->value, $cm)) {
                $fr->value = "{$cm[1]}<h3 class=\"pavfn pavfnsp\">{$title}:</h3> "
                    . substr($fr->value, strlen($cm[1]));
            } else {
                $fr->value = "<h3 class=\"pavfn pavfnsp\">{$title}:</h3> {$fr->value}";
            }
            $fr->value_long = false;
            $fr->title = "";
        }
    }

    /** @param list<PaperTableFieldRender> $rgroup
     * @param int $vos
     * @return string */
    private function _group_name_html($rgroup, $vos) {
        $t1 = $t2 = $t3 = null;
        $group_names = [];
        foreach ($rgroup as $r) {
            if ($r->view_state >= $vos) {
                $title = $r->option->title();
                $group_names[] = $title;
                if ($r->option->id === -1005) {
                    $t1 = $title;
                } else if ($r->option->has_document()) {
                    $t2 = "Attachments";
                } else {
                    $t3 = "Options";
                }
            }
        }
        $group_types = [];
        $t1 !== null && ($group_types[] = $t1);
        $t2 !== null && ($group_types[] = $t2);
        $t3 !== null && ($group_types[] = $t3);
        return Ftext::as(5, $this->conf->_i("sfgroup",
            new FmtArg("group", $rgroup[0]->option->page_group()),
            new FmtArg("sf", $group_names), new FmtArg("types", $group_types)));
    }

    private function _print_pre_status_feedback() {
        if (($psf = MessageSet::feedback_html($this->pre_status_feedback ?? []))) {
            echo '<div class="mb-3">', $psf, '</div>';
        }
    }

    private function _print_accept_decline() {
        $rrow = $this->editrrow;
        if ($rrow->reviewId <= 0
            || $rrow->reviewType >= REVIEW_SECONDARY
            || $rrow->reviewStatus > ReviewInfo::RS_ACKNOWLEDGED
            || !$this->user->can_edit_review($this->prow, $rrow)) {
            return;
        }
        $acc = $rrow->reviewStatus === ReviewInfo::RS_ACKNOWLEDGED;
        echo Ht::form("", ["method" => "post", "class" => ($acc ? "msg" : "msg msg-warning") . ' d-flex demargin remargin-left remargin-right']),
            '<div class="flex-grow-1 align-self-center">';
        if ($acc) {
            echo 'Thank you for confirming your intention to finish this review.';
        } else if ($rrow->requestedBy
                   && ($requester = $this->conf->user_by_id($rrow->requestedBy, USER_SLICE))) {
            echo 'Please take a moment to accept or decline ' . Text::nameo_h($requester, NAME_P) . '’s review request.';
        } else {
            echo 'Please take a moment to accept or decline our review request.';
        }
        echo '</div><div class="aabr align-self-center">';
        // develop arguments for form actions
        $rarg = ["p" => $rrow->paperId, "r" => $rrow->reviewId];
        if ($this->user->contactId === $rrow->contactId
            && !$this->user->reviewer_capability($rrow->paperId)
            && ($racap = ReviewAccept_Capability::make($rrow))) {
            $rarg["cap"] = $racap->salt;
        }
        if ($acc) {
            echo '<div class="aabut">', Ht::submit("Decline review after all", ["class" => "btn-danger ui js-acceptish-review", "formaction" => $this->conf->hoturl("=api/declinereview", $rarg)]), '</div>';
        } else {
            echo '<div class="aabut">', Ht::submit("Decline", ["class" => "btn-danger ui js-acceptish-review", "formaction" => $this->conf->hoturl("=api/declinereview", $rarg)]), '</div>',
                '<div class="aabut">', Ht::submit("Accept", ["class" => "btn-success ui js-acceptish-review", "formaction" => $this->conf->hoturl("=api/acceptreview", $rarg)]), '</div>';
        }
        echo '</div></form>';
        if ($rrow->reviewStatus === ReviewInfo::RS_EMPTY) {
            $this->unfold_all = true;
        }
    }

    private function _print_decline_reason(Contact $capu, ReviewRefusalInfo $refusal) {
        echo $this->conf->hotform("=api/declinereview", ["p" => $this->prow->paperId, "r" => $refusal->refusedReviewId],
            ["class" => "msg msg-warning demargin remargin-left remargin-right ui-submit js-acceptish-review"]);
        echo '<p>You have declined to complete this review. Thank you for informing us.</p>',
            '<div class="f-i mt-3"><label for="declinereason">Optional explanation</label>',
            (empty($refusal->reason) ? '<div class="field-d">If you’d like, you may enter a brief explanation here.</div>' : ''),
            Ht::textarea("reason", $refusal->reason ?? "", ["rows" => 3, "cols" => 40, "spellcheck" => true, "class" => "w-text", "id" => "declinereason"]),
            '</div><div class="aab mt-3">',
            '<div class="aabut">', Ht::submit("Save explanation", ["class" => "btn-primary"]), '</div>';
        if ($this->conf->time_review($refusal->reviewRound, $refusal->refusedReviewType, true)) {
            echo '<div class="aabut">', Ht::submit("Accept review after all", ["formaction" => $this->conf->hoturl("=api/acceptreview", ["p" => $this->prow->paperId, "r" => $refusal->refusedReviewId]), "class" => "ui js-acceptish-review"]), '</div>';
        }
        echo '</div></form>';
    }

    private function _print_normal_body() {
        // pre-status feedback
        $this->_print_pre_status_feedback();

        // review accept/decline message
        if ($this->mode === "re"
            && $this->editrrow
            && $this->editrrow->reviewStatus <= ReviewInfo::RS_ACKNOWLEDGED
            && $this->user->is_my_review($this->editrrow)) {
            $this->_print_accept_decline();
        } else if ($this->mode === "p"
                   && $this->qreq->page() === "review"
                   && ($capu = $this->user->reviewer_capability_user($this->prow))) {
            $refusals = $this->prow->review_refusals_by_user($capu);
            if ($refusals && $refusals[0]->refusedReviewId) {
                $this->_print_decline_reason($capu, $refusals[0]);
            } else {
                echo "<div class=\"msg msg-warning demargin remargin-left remargin-right\"><p>Your review for this {$this->conf->snouns[0]} is currently inaccessible.</p></div>";
            }
        }

        $this->_print_foldpaper_div();

        // Prevent outline from skipping a level; hidden except for a11y
        // because the paper title already reads as the visible heading.
        echo '<h2 class="sr-only">', htmlspecialchars($this->conf->snouns[2]), "</h2>\n";

        // status
        list($class, $name) = $this->prow->status_class_and_name($this->user);
        echo '<p class="pgsm"><span class="pstat ', $class, '">',
            htmlspecialchars($name), "</span></p>";

        $renders = [];
        $fr = (new FieldRender(FieldRender::CFHTML | FieldRender::CFPAGE))->set_table($this);
        foreach ($this->prow->page_fields() as $o) {
            if ($o->display() < PaperOption::DISP_TOP
                || $o->display() > PaperOption::DISP_REST
                || ($vos = $this->user->view_option_state($this->prow, $o)) === 0) {
                continue;
            }

            $fr->clear();
            $o->render($fr, $this->prow->force_option($o));
            if (!$fr->is_empty()) {
                $this->clean_render($o, $fr);
                $renders[] = new PaperTableFieldRender($o, $vos, $fr);
            }
        }

        $lasto1 = null;
        $in_paperinfo_i = false;
        $i = 0;
        $nr = count($renders);
        while ($i !== $nr) {
            $rgroup = [$renders[$i]];
            ++$i;
            if (!$rgroup[0]) {
                continue;
            }
            $o1 = $rgroup[0]->option;
            $pg1 = $o1->page_group();

            // When folding is allowed, groups are collapsible sections. When
            // it isn't, groups in the `rest` position are not shown as groups;
            // other groups show under a heading, without collapsing.
            $grouped = $pg1 !== null
                && ($this->allow_folds || $o1->display() !== PaperOption::DISP_REST);

            // collect group
            if ($grouped) {
                for ($j = $i; $j !== $nr; ++$j) {
                    if ($renders[$j]
                        && $renders[$j]->option->page_group() === $pg1) {
                        $rgroup[] = $renders[$j];
                        if ($i === $j) {
                            ++$i;
                        } else {
                            $renders[$j] = null;
                        }
                    }
                }
            }

            // compute view state
            $nvos1 = 0;
            foreach ($rgroup as $r) {
                if ($r->view_state === 1)
                    ++$nvos1;
            }

            // change column
            if ($o1->display() >= PaperOption::DISP_LEFT) {
                if (!$lasto1 || $lasto1->display() < PaperOption::DISP_LEFT) {
                    echo '<div class="paperinfo"><div class="paperinfo-c">';
                } else if ($o1->display() >= PaperOption::DISP_RIGHT
                           && $lasto1->display() < PaperOption::DISP_RIGHT) {
                    if ($in_paperinfo_i) {
                        echo '</div>'; // paperinfo-i
                        $in_paperinfo_i = false;
                    }
                    echo '</div><div class="paperinfo-c">';
                }
                if ($o1->page_expand) {
                    if ($in_paperinfo_i) {
                        echo '</div>';
                        $in_paperinfo_i = false;
                    }
                    if ($this->_allow_collapse[$o1->formid] ?? false) {
                        echo "<div class=\"paperinfo-i paperinfo-i-expand collapsed need-fold-storage fold-storage-hidden\" data-fold-storage=\"p.{$o1->formid}\">";
                        // activate the need-fold-storage ASAP
                        Ht::stash_script("hotcrp.fold_storage()");
                    } else {
                        echo '<div class="paperinfo-i paperinfo-i-expand">';
                    }
                } else if (!$in_paperinfo_i) {
                    echo '<div class="paperinfo-i">';
                    $in_paperinfo_i = true;
                }
            }

            // echo start of group
            if ($grouped) {
                if ($nvos1 === 0 || $nvos1 === count($rgroup)) {
                    $group_html = $this->_group_name_html($rgroup, $nvos1 === 0 ? 2 : 1);
                } else {
                    $group_html = $this->_group_name_html($rgroup, 2);
                    $gn1 = $this->_group_name_html($rgroup, 1);
                    if ($group_html !== $gn1) {
                        $group_html = "<span class=\"fn8\">{$group_html}</span><span class=\"fx8\">{$gn1}</span>";
                    }
                }

                $class = "pg";
                if ($nvos1 === count($rgroup)) {
                    $class .= " fx8";
                }
                $want_fold = $this->allow_folds
                    && ($this->_allow_collapse[$pg1] ?? false);
                if ($want_fold && $rgroup[0]->title_html !== "") {
                    $group_html = "<span class=\"ifnx\">{$group_html}</span><span class=\"ifx\">" . $rgroup[0]->title_html . '</span>';
                    $rgroup[0]->title_html = false;
                    $rgroup[0]->value = '<div class="'
                        . ($rgroup[0]->value_long ? "pg" : "pgsm")
                        . ' pavb">' . $rgroup[0]->value . '</div>';
                        $class .= " collapsed";
                }
                if ($want_fold) {
                    $pg1h = Ht::escape_attr($pg1);
                    echo "<div id=\"sg-{$pg1h}\" class=\"{$class} collapsed need-fold-storage fold-storage-hidden\" data-fold-storage=\"p.{$pg1h}\"><div class=\"pavt ui js-foldup\"><h3 class=\"pavfn\">",
                        '<button type="button" class="q ui js-foldup" title="Toggle visibility" aria-expanded="false" aria-controls="sg-', $pg1h, ':body">',
                        aria_expander(), $group_html,
                        '</button></h3></div><div class="pg" id="sg-', $pg1h, ':body" hidden>',
                        Ht::unstash_script("hotcrp.fold_storage.call(\$\$(" . json_encode_browser("sg-{$pg1}") . "))");
                } else {
                    echo "<div class=\"{$class}\"><div class=\"pavt\"><h3 class=\"pavfn\">",
                        $group_html,
                        '</h3></div><div class="pg">';
                }
            }

            // echo contents
            foreach ($rgroup as $r) {
                if ($r->value_long === false
                    || (!$r->value_long && $r->title_html === "")) {
                    $class = "pgsm";
                } else {
                    $class = "pg";
                }
                if ($r->value === ""
                    || ($r->title_html === "" && preg_match('/\A(?:[^<]|<a|<span)/i', $r->value))) {
                    $class .= " outdent";
                }
                if ($r->view_state === 1) {
                    $class .= " fx8";
                }
                if ($r->title_html === false) {
                    echo $r->value;
                } else if ($r->title_html === "") {
                    echo '<div class="', $class, '">', $r->value, '</div>';
                } else if ($r->value === "") {
                    echo '<div class="', $class, '"><h3 class="pavfn">', $r->title_html, '</h3></div>';
                } else {
                    echo '<div class="', $class, '"><div class="pavt"><h3 class="pavfn">', $r->title_html, '</h3></div><div class="pavb">', $r->value, '</div></div>';
                }
            }

            // echo end of group
            if ($grouped) {
                echo '</div></div>';
            }
            if ($o1->display() >= PaperOption::DISP_LEFT
                && $o1->page_expand) {
                echo '</div>';
            }
            $lasto1 = $o1;
        }

        // close out display
        if ($in_paperinfo_i) {
            echo '</div>';
        }
        if ($lasto1 && $lasto1->display() >= PaperOption::DISP_LEFT) {
            echo '</div></div>';
        }
        echo '</div>'; // #foldpaper
    }


    private function _paper_article_open() {
        if ($this->prow->paperId <= 0) {
            return '<article class="s-paper">';
        }
        return "<article id=\"p{$this->prow->paperId}\" class=\"s-paper\">";
    }

    private function _print_papstrip_framework() {
        if (!$this->npapstrip) {
            echo $this->_paper_article_open(),
                '<div class="pcard-left">',
                '<section class="pspcard" aria-label="Submission properties">',
                '<div class="ui pspcard-fold">',
                // The whole summary stays clickable for pointer users, but the
                // affordance must also be a real control: this is the only way
                // into the papstrip at narrow widths.
                '<div style="float:right;margin-left:1em;cursor:pointer"><button type="button" class="q psfn" aria-controls="s-pspcard-open" aria-label="More submission properties">More ', expander(true), '</button></div>';

            if (($viewable = $this->prow->sorted_viewable_tags($this->user))) {
                $tagger = new Tagger($this->user);
                echo '<span class="psfn">Tags:</span> ',
                    $tagger->unparse_link($viewable);
            } else {
                echo '<hr class="c">';
            }

            echo '</div><div id="s-pspcard-open" class="pspcard-open">';
        }
        ++$this->npapstrip;
    }

    private function _ps_start($psid, $extra = null) {
        $this->_print_papstrip_framework();
        $this->_psid = $psid;
        echo "<div id=\"s-{$psid}\" class=\"s-ps";
        if ($extra) {
            if (isset($extra["class"])) {
                echo " ", $extra["class"];
            }
            foreach ($extra as $k => $v) {
                if ($k !== "class")
                    echo "\" {$k}=\"", Ht::escape_attr($v);
            }
        }
        echo '" role="group" aria-labelledby="', self::ps_label_id($psid), '">';
    }

    /** @param string $psid
     * @param bool $open
     * @param array<string,mixed> $extra */
    private function _ps_start_expandable($psid, $open, $extra = null) {
        $extra["class"] = Ht::add_tokens($open ? "expanded" : "collapsed", $extra["class"] ?? null);
        $this->_ps_start($psid, $extra);
    }

    private function _print_ps_lead_shepherd($type, $name) {
        $editable = $type === "manager" ? $this->user->privChair : $this->admin;
        $extrev_shepherd = $type === "shepherd" && $this->conf->setting("extrev_shepherd");

        $field = $type . "ContactId";
        if ($this->prow->$field == 0 && !$editable) {
            return;
        }
        $value = $this->prow->$field;

        $this->_ps_start_expandable($type, false, $editable ? ["class" => "ui-fold js-unfold-pcselector js-fold-focus need-paper-select-api"] : []);
        echo $this->papt($name, [
                "type" => "ps", "fold" => $editable ? "x" : false,
                "aria-controls" => "f-{$type}"
            ]);
        if (!$value) {
            $n = "";
        } else if (($p = $this->conf->user_by_id($value, USER_SLICE))
                   && ($p->isPC
                       || ($extrev_shepherd && $this->prow->review_type($p) == REVIEW_EXTERNAL))) {
            $n = $this->user->reviewer_html_for($p);
        } else {
            $n = "<strong>[removed from PC]</strong>";
        }
        echo '<div class="s-psopen"><p class="ifnx odname js-psedit-result">',
            $n, '</p></div>';

        if ($editable) {
            $this->conf->stash_hotcrp_pc($this->user);
            $selopt = "0 assignable";
            if ($type === "shepherd" && $this->conf->setting("extrev_shepherd")) {
                $selopt .= " extrev";
            }
            echo "<form id=\"f-{$type}\" class=\"ui-submit uin\" hidden>",
                Ht::select($type, [], 0, ["class" => "w-99 want-focus", "data-pcselector-options" => $selopt . " selected", "data-pcselector-selected" => $value, "aria-label" => $name]),
                '</form>';
        }

        echo "</div>\n";
    }

    /** @param ?string $tag
     * @return array{list<MessageItem>,list<MessageItem>} */
    private function tag_messages($tag) {
        if (!$this->_tagreport) {
            $this->_tagreport = Tags_API::tagmessages($this->user, $this->prow, null);
        }
        $m0 = $m1 = [];
        foreach ($this->_tagreport->message_list as $mi) {
            if ($tag !== null) {
                if (strcasecmp($mi->context ?? "", $tag) !== 0) {
                    continue;
                } else if (preg_match('/\A<5><a.*?<\/a>(?:: )*(.*)\z/', $mi->message, $m)) {
                    $mi = $mi->with(["message" => "<5>" . $m[1]]);
                }
            }
            $m0[] = $mi;
            if ($mi->status > 0) {
                $m1[] = $mi;
            }
        }
        return [$m0, $m1];
    }

    function print_ps_tags() {
        // Note that tags MUST NOT contain HTML special characters.
        if (!$this->prow->paperId
            || !$this->user->can_view_tags($this->prow)) {
            return;
        }

        $tags = $this->prow->all_tags_text();
        $tagger = new Tagger($this->user);
        $viewable = $this->prow->sorted_viewable_tags($this->user);
        $tx = $tagger->unparse_link($viewable);
        $editable = $this->user->can_edit_some_tag($this->prow);
        if (!$editable) {
            $this->_ps_start("tags");
            echo $this->papt("Tags", ["type" => "ps"]),
                '<div class="js-tag-result">', ($tx === "" ? "None" : $tx), '</div>',
                '</div>';
            return;
        }

        $is_sitewide = !$this->user->can_edit_most_tags($this->prow);
        $this->_ps_start_expandable("tags", false, [
            "class" => "ui-fold js-fold-focus"
        ]);
        echo $this->papt(Ht::label("Tags", "k-tags", ["class" => "link-hover"]), [
                "type" => "ps", "fold" => "xx",
                "aria-controls" => "f-tags",
                "aria-label" => "Edit tags"
            ]);

        // tag messages
        [$treport, $treport_warn] = $this->tag_messages(null);

        // collapsed version
        if (empty($treport_warn)) {
            echo '<ul class="ifnx want-tag-report-warnings feedback-list" hidden></ul>';
        } else {
            echo '<ul class="ifnx want-tag-report-warnings feedback-list">',
                join("", MessageSet::feedback_html_items($treport_warn, true)), "</ul>";
        }
        echo '<div class="ifnx js-tag-result">', $tx === "" ? "None" : $tx, '</div>';

        // expanded version
        echo Ht::form("", [
                "id" => "f-tags",
                "data-pid" => $this->prow->paperId,
                "class" => "ui need-diff-check need-unload-protection need-tag-form expanded-if-differs",
                "hidden" => true
            ]);
        if (empty($treport)) {
            echo '<ul class="want-tag-report feedback-list" hidden></ul>';
        } else {
            echo '<ul class="want-tag-report feedback-list">',
                join("", MessageSet::feedback_html_items($treport, true)), "</ul>";
        }
        if ($is_sitewide) {
            echo "<p class=\"feedback is-warning\">You have a conflict with this {$this->conf->snouns[0]}, so you can only edit selected tags.";
            if ($this->user->allow_admin($this->prow)) {
                echo ' ', $this->conf->selflink("Override your conflict", $this->qreq, ["forceShow" => 1]), ' to view and edit all tags.';
            }
            echo '</p>';
        }
        $editable_tags = $this->prow->sorted_editable_tags($this->user);
        echo '<textarea cols="20" rows="4" name="tags" class="w-99 want-focus need-suggest mf-label ',
            $is_sitewide ? "sitewide-editable-tags" : "editable-tags suggest-emoji-codes",
            ' need-autogrow" spellcheck="false" id="k-tags">',
            $tagger->unparse($editable_tags),
            '</textarea><div class="aab flex-row-reverse mt-1"><div class="aabut">',
            Ht::submit("save", "Save", ["class" => "btn-primary"]),
            '</div><div class="aabut">',
            Ht::submit("cancel", "Cancel"),
            "</div></div>",
            '<span class="hint">', $this->conf->hotlink("Learn more", "help", ["t" => "tags"]), ' <span class="barsep">·</span> <strong>Tip:</strong> Twiddle tags like “~tag” are visible only to you.</span>',
            "</form>",
            "</div>\n";
    }

    private function papstrip_onetag_begin() {
        // Tags can contain ID separators, so number tag sections instead
        ++$this->_ntagps;
        $this->_ps_start("tag-{$this->_ntagps}", ["class" => "s-ps-tag collapsed ui-fold js-fold-focus"]);
    }

    /** @param string $tag
     * @param 'rank'|'allotment'|'approval' $type
     * @return string */
    private function papstrip_onetag_result($tag, $type) {
        // js-tag-index [is-tag-votish] [is-tag-report]
        $mytag = "{$this->user->contactId}~{$tag}";
        $myval = $this->prow->tag_value($mytag);
        if (!$this->user->can_view_tag($this->prow, $tag)) {
            if ($type === "approval") {
                return "";
            } else if ($myval === null) {
                return "<span class=\"js-tag-index\" data-tag=\"{$mytag}\" data-prefix=\": \"></span>";
            } else {
                return "<span class=\"js-tag-index\" data-tag=\"{$mytag}\" data-prefix=\": \">: {$myval}</span>";
            }
        }

        $totval = $this->prow->tag_value($tag);
        $report = $type !== "rank" && $this->user->can_view_peruser_tag($this->prow, $tag);
        $repclass = $report ? " is-tag-report" : "";
        if ($totval === null) {
            $mytext = $myval === null || $type === "approval" ? "" : ": {$myval}";
            return "<span class=\"js-tag-index is-tag-votish ifnx{$repclass}\" data-tag=\"{$mytag}\" data-vote-type=\"{$type}\">{$mytext}</span>";
        }

        $sort = $type === "rank" ? "#{$tag}" : "-#{$tag}";
        $totword = $type === "rank" ? "overall" : "total";
        if ($report) {
            $js = ["class" => "q need-tooltip", "data-tooltip-anchor" => "h", "data-tooltip-info" => "votereport", "data-tag" => $tag];
        } else {
            $js = ["class" => "q"];
        }
        $totlink = $this->conf->hotlink("{$totval} {$totword}", "search", ["q" => "show:#{$tag} sort:{$sort}"], $js);
        $mytext = $myval === null || $type === "approval" ? "" : "{$myval}, ";
        return "<span class=\"js-tag-index is-tag-votish ifnx{$repclass}\" data-tag=\"{$tag}\" data-vote-type=\"{$type}\">: {$mytext}{$totlink}</span>";
    }

    /** @param string $tag
     * @return string */
    private function onetag($tag) {
        if (($color = $this->conf->tags()->color_classes($tag))) {
            return "<span class=\"{$color} taghh\">#{$tag}</span>";
        }
        return "#{$tag}";
    }

    /** @param TagInfo $ti
     * @param 'rank'|'allotment'|'approval' $type
     * @return string */
    private function papstrip_onetag_heading($ti, $type) {
        $s = $this->onetag($ti->tag);
        if ($type === "rank") {
            return "{$s} rank";
        } else if ($type === "approval"
                   || $ti->allotment === 1.0) {
            return "{$s} vote";
        }
        return "{$s} votes";
    }

    /** @param TagInfo $ti
     * @param 'rank'|'allotment'|'approval' $type */
    private function papstrip_onetag_nonpc($ti, $type) {
        if (!$this->user->can_view_tag($this->prow, $ti->tag)
            || $this->prow->tag_value($ti->tag) === null) {
            return;
        }
        $mytag = "{$this->user->contactId}~{$ti->tag}";
        $this->papstrip_onetag_begin();
        echo $this->papt($this->papstrip_onetag_heading($ti, $type),
                ["type" => "ps", "rest" => $this->papstrip_onetag_result($ti->tag, $type)]),
            "</div>\n";
    }

    /** @param TagInfo $ti */
    private function papstrip_rank($ti) {
        if (!$this->user->is_pc_member()) {
            $this->papstrip_onetag_nonpc($ti, "rank");
            return;
        }

        $mytag = "{$this->user->contactId}~{$ti->tag}";
        $this->papstrip_onetag_begin();
        $myval = $this->prow->tag_value($mytag);
        echo $this->papt(Ht::label($this->papstrip_onetag_heading($ti, "rank"), "tag:~{$ti->tag}#{$this->prow->paperId}"),
                ["type" => "ps", "fold" => "xx", "fnclass" => "mf",
                 "aria-controls" => "f-tag:{$mytag}",
                 "aria-label" => "Edit #~{$ti->tag} rank",
                 "rest" => $this->papstrip_onetag_result($ti->tag, "rank")]),
            "<form id=\"f-tag:{$mytag}\" class=\"ui-submit uin\" hidden><div class=\"mf\">",
            Ht::entry("tagindex", $myval ?? "",
                ["size" => 4, "class" => "uich js-tag-index want-focus",
                 "data-tag" => $mytag, "data-pid" => $this->prow->paperId,
                 "inputmode" => "decimal",
                 "id" => "tag:~{$ti->tag}#{$this->prow->paperId}"]),
            ' <span class="barsep">·</span> ',
            $this->conf->hotlink("Edit all", "search", ["q" => "editsort:#~{$ti->tag}"]),
            '</div><div class="hint" style="margin-top:4px"><strong>Tip:</strong> ', $this->conf->hotlink("Search “editsort:#~{$ti->tag}”", "search", ["q" => "editsort:#~{$ti->tag}"]), " to drag and drop your ranking, or ", $this->conf->hotlink("use offline reviewing", "offline"), ' to rank many papers at once.</div>',
            "</form></div>\n";
    }

    /** @param TagInfo $ti
     * @param float $allotment */
    private function papstrip_allotment($ti, $allotment) {
        if (!$this->user->is_pc_member()) {
            $this->papstrip_onetag_nonpc($ti, "allotment");
            return;
        }

        $mytag = "{$this->user->contactId}~{$ti->tag}";
        $this->papstrip_onetag_begin();
        $myval = $this->prow->tag_value($mytag);
        [$treport, $treport_warn] = $this->tag_messages($ti->tag);
        if ($ti->allotment === 1.0 && ($myval === null || $myval === 1.0)) {
            $this->papstrip_finish_approval($ti, $mytag, $myval, $treport);
            return;
        }
        echo $this->papt(Ht::label($this->papstrip_onetag_heading($ti, "allotment"), "tag:~{$ti->tag}#{$this->prow->paperId}"),
                ["type" => "ps", "fold" => "xx",
                 "aria-controls" => "f-tag:{$mytag}",
                 "aria-label" => "Edit #~{$ti->tag} votes",
                 "rest" => $this->papstrip_onetag_result($ti->tag, "allotment")]),
            "<form id=\"f-tag:{$mytag}\" class=\"ui-submit uin mf\" hidden>",
            empty($treport) ? "" : MessageSet::feedback_html($treport),
            Ht::entry("tagindex", $myval ?? "",
                ["size" => 4, "class" => "uich js-tag-index want-focus mr-1",
                 "data-tag" => $mytag, "data-pid" => $this->prow->paperId,
                 "inputmode" => "decimal",
                 "id" => "tag:~{$ti->tag}#{$this->prow->paperId}"]),
            " of {$allotment}",
            ' <span class="barsep">·</span> ',
            $this->conf->hotlink("Edit all", "search", ["q" => "editsort:-#~{$ti->tag}"]),
            "</form></div>\n";
    }

    /** @param TagInfo $ti */
    private function papstrip_approval($ti) {
        if (!$this->user->is_pc_member()) {
            $this->papstrip_onetag_nonpc($ti, "approval");
            return;
        }

        $mytag = "{$this->user->contactId}~{$ti->tag}";
        $this->papstrip_onetag_begin();
        $this->papstrip_finish_approval($ti, $mytag, $this->prow->tag_value($mytag), []);
    }

    /** @param TagInfo $ti
     * @param string $mytag
     * @param ?float $myval
     * @param list<MessageItem> $treport */
    private function papstrip_finish_approval($ti, $mytag, $myval, $treport) {
        $xt = $this->onetag($ti->tag) . " vote";
        $value = $ti->is(TagInfo::TF_APPROVAL) ? "0" : "1";
        echo $this->papt('<label class="checki d-inline"><span class="checkc">'
                    . Ht::checkbox("tagindex", $value, $myval !== null,
                        ["class" => "ui js-tag-index want-focus",
                         "data-tag" => $mytag, "data-pid" => $this->prow->paperId,
                         "id" => "tag:~{$ti->tag}#{$this->prow->paperId}"])
                    . "</span>{$xt}</label>",
                ["type" => "ps", "fold" => "xx",
                 "aria-controls" => "s-{$this->_psid}:body",
                 "aria-label" => "Show #{$ti->tag} vote details",
                 "divclass" => "mf",
                 "rest" => $this->papstrip_onetag_result($ti->tag, "approval")]),
            "<div id=\"s-{$this->_psid}:body\" hidden>",
            empty($treport) ? "" : MessageSet::feedback_html($treport),
            $this->conf->hotlink("Edit all", "search", ["q" => "editsort:-#~{$ti->tag}"]),
            "</div></div>\n";
    }

    function print_ps_follow() {
        if ($this->prow->timeSubmitted <= 0
            || $this->user->contactId <= 0
            || ($this->prow->has_conflict($this->user)
                && !$this->prow->has_author($this->user)
                && !$this->user->is_override_conflict())) {
            return;
        }

        $this->_ps_start("follow");
        echo $this->papt('<label><span class="checkc">'
                . Ht::checkbox("follow", 1, $this->user->following_reviews($this->prow, CommentInfo::CTM_TOPIC), ["class" => "uich js-follow-change"])
                . '</span>Email notification</label>',
                ["type" => "ps", "fnclass" => "checki"]),
            "<div class=\"pshint\">Select to receive email on updates to reviews and comments.</div></div>\n";
    }


    // Functions for editing

    /** @param int $t
     * @param string $noun
     * @return string */
    function deadline_is($t, $noun = "deadline") {
        if ($t <= 0) {
            return "";
        }
        $ts = $this->conf->unparse_time_with_local_span($t);
        return Conf::$now < $t ? " The {$noun} is {$ts}." : " The {$noun} was {$ts}.";
    }

    private function _deadline_override_message() {
        if ($this->admin) {
            return " As an administrator, you can make changes anyway.";
        }
        return "";
    }

    /** @param int $status
     * @param string $m */
    private function _main_message($status, $m) {
        $this->edit_status->append_item(new MessageItem($status, ":main", $m));
    }

    private function _edit_message_new_paper_deadline(SubmissionRound $sr) {
        if ($sr->open <= 0 || $sr->open > Conf::$now) {
            $msg = "<5>The site is not open for {$this->conf->snouns[1]}." . $this->_deadline_override_message();
        } else {
            $msg = '<5>The ' . $this->conf->hotlink("deadline", "deadlines") . " for registering {$this->conf->snouns[1]} has passed." . $this->deadline_is($sr->register) . $this->_deadline_override_message();
        }
        $this->_main_message($this->admin ? 1 : 2, $msg);
    }

    private function _edit_message_new_paper() {
        $sr = $this->prow->submission_round();
        if ($this->admin || $sr->time_register(true)) {
            $mt = [
                $this->conf->_("<5>Enter information about your {submission}."),
                $this->conf->_("<5>{Submissions} must be registered by {register:time} and completed by {submit:time}.", new FmtArg("register", $sr->register), new FmtArg("submit", $sr->submit))
            ];
            if ($sr->register > 0 && ($sr->submit <= 0 || $sr->register < $sr->submit)) {
                $popt = $this->conf->option_by_id(DTYPE_SUBMISSION);
                if ($popt->test_exists($this->prow)
                    && $popt->required !== PaperOption::REQ_REGISTER) {
                    $mt[] = $this->conf->_("<5>{sf_submission} is not required to register.", new FmtArg("sf_submission", $popt->missing_title(), 0));
                }
            }
            if (($mtx = Ftext::join_nonempty(" ", $mt)) !== "") {
                $this->_main_message(0, $mtx);
            }
            if (($v = $this->conf->_i("submit"))) {
                if (!Ftext::is_ftext($v)) {
                    $v = "<5>{$v}";
                }
                $this->_main_message(0, $v);
            }
        }
        if (!$sr->time_register(true)) {
            $this->_edit_message_new_paper_deadline($sr);
            $this->quit = $this->quit || !$this->admin;
        }
    }

    private function _edit_message_withdrawn($is_author) {
        if ($this->user->can_revive_paper($this->prow)) {
            if ($is_author
                || $this->prow->author_user()->can_revive_paper($this->prow)) {
                $sr = $this->prow->submission_round();
                $this->_main_message(1, "<5>This {$this->conf->snouns[0]} has been withdrawn, but can still be revived." . $this->deadline_is($sr->submit));
            } else {
                $this->_main_message(1, "<5>This {$this->conf->snouns[0]} has been withdrawn. As an administrator, you can revive it.");
            }
        } else {
            $this->_main_message(1, "<5>This {$this->conf->snouns[0]} has been withdrawn.");
        }
    }

    private function _edit_message_not_submitted($is_author) {
        $missing = PaperTable::missing_required_fields($this->prow);
        if ($missing) {
            $this->_main_message(MessageSet::URGENT_NOTE, $this->conf->_("<5>This {submission} is not ready for review. Required fields {:list} are incomplete.", PaperTable::field_title_links($missing, "missing_title")));
        }

        $auuser = $is_author ? $this->user : $this->prow->author_user();
        $sr = $this->prow->submission_round();
        $whyNot = $auuser->perm_edit_paper($this->prow);
        if (!$whyNot) {
            if (!$missing) {
                $this->_main_message(MessageSet::URGENT_NOTE, "<5><strong>" . $this->conf->_5("<5>This {submission} is marked as not ready for review.") . "</strong>");
            }
            $this->_main_message(MessageSet::URGENT_NOTE, $this->conf->_c("paper_edit", "<0>Incomplete {submissions} will not be evaluated.", new FmtArg("deadline", $sr->submit)));
            return;
        }

        $editable = !$is_author && $this->user->can_edit_paper($this->prow);
        if (isset($whyNot["frozen"])
            && $auuser->can_finalize_paper($this->prow)
            && !$missing) {
            $this->_main_message(1, "<5>This {$this->conf->snouns[0]} is not ready for review. Its content is frozen, but the current version can be still be submitted for review." . $this->deadline_is($sr->submit) . $this->_deadline_override_message());
            return;
        }

        if (isset($whyNot["deadline"])) {
            if ($sr->submit <= 0 || Conf::$now <= $sr->submit + $sr->grace) {
                $this->_main_message(1, '<5>The site is not open for updates at the moment.' . $this->_deadline_override_message());
            } else {
                $this->_main_message(1, "<5>The " . $this->conf->hotlink("submission deadline", "deadlines") . " has passed and this {$this->conf->snouns[0]} will not be reviewed." . $this->deadline_is($sr->submit) . $this->_draft_exempt_message() . $this->_deadline_override_message());
            }
        } else {
            $this->_main_message(MessageSet::URGENT_NOTE, "<5>This {$this->conf->snouns[0]} is not ready for review and can’t be changed further. It will not be reviewed." . $this->_draft_exempt_message() . $this->_deadline_override_message());
        }
    }

    /** @param DecisionInfo $viewable_decision
     * @param bool $is_author */
    private function _edit_message_submitted($viewable_decision, $is_author) {
        $sr = $this->prow->submission_round();
        if ($this->conf->allow_final_versions()
            && $viewable_decision->sign > 0) {
            if ($this->user->can_edit_paper($this->prow)) {
                if (($t = $this->conf->_i5("finalsubmit", new FmtArg("deadline", $this->deadline_is($sr->final_soft))))) {
                    $this->_main_message(MessageSet::SUCCESS, "<5>" . $t);
                }
            } else if ($this->mode === "edit") {
                $this->_main_message(1, $this->_edit_message_closed("final") . $this->_deadline_override_message());
            }
        } else if ($this->user->can_edit_paper($this->prow)) {
            if ($this->mode === "edit"
                && (!$this->edit_status || !$this->edit_status->has_error())) {
                if (!$is_author) {
                    $this->_main_message(MessageSet::SUCCESS, "<5>This {$this->conf->snouns[0]} is ready for review.");
                } else {
                    $dl = $this->deadline_is($sr->resubmit, $sr->resubmit > $sr->submit ? "resubmission deadline" : "submission deadline");
                    $this->_main_message(MessageSet::SUCCESS, "<5>This {$this->conf->snouns[0]} is ready for review. You do not need to take further action, but you can still make changes if you wish.{$dl}");
                }
            }
        } else if ($this->mode === "edit") {
            $this->_main_message(MessageSet::MARKED_NOTE, $this->_edit_message_closed("review") . $this->_deadline_override_message());
        }
    }

    /** Return the deadline-exempt fields the viewer can still edit
     * although the paper’s deadline has passed.
     * @param bool $include_contacts
     * @return list<PaperOption> */
    private function _deadline_exempt_editable_fields($include_contacts) {
        $state_ok = $this->user->edit_paper_state($this->prow) >= 0;
        $fields = [];
        foreach ($this->prow->form_fields() as $o) {
            if ($o->id === PaperOption::CONTACTSID
                ? $include_contacts
                : $state_ok && $o->deadline_exempt()) {
                if ($this->user->can_edit_option($this->prow, $o))
                    $fields[] = $o;
            }
        }
        return $fields;
    }

    /** Return a sentence naming the deadline-exempt fields an author of
     * an expired draft can still edit, or the empty string.
     * @return string */
    private function _draft_exempt_message() {
        $fields = $this->_deadline_exempt_editable_fields(false);
        if (empty($fields)) {
            return "";
        }
        return " " . $this->conf->_("<5>You can still edit its {fields:list or}.",
            new FmtArg("fields", self::field_title_links($fields, "edit_title"), 5));
    }

    /** Return the message for a submitted paper whose deadline has passed,
     * naming the deadline-exempt fields the viewer can still edit.
     * @param 'review'|'final' $phase
     * @return string */
    private function _edit_message_closed($phase) {
        $fields = $this->_deadline_exempt_editable_fields(true);
        return $this->conf->_("<5>This {submission} is under review. You can still edit its {fields:list or}, but other fields can’t be changed.",
            new FmtArg("fields", self::field_title_links($fields, "edit_title"), 5),
            new FmtArg("can_withdraw", $this->user->can_withdraw_paper($this->prow, true)),
            new FmtArg("phase", $phase));
    }

    /** @param iterable<PaperOption> $fields
     * @param 'title'|'edit_title'|'missing_title' $title_method
     * @return list<string> */
    static function field_title_links($fields, $title_method) {
        $x = [];
        foreach ($fields as $o) {
            $x[] = Ht::link(htmlspecialchars($o->$title_method()), "#" . $o->readable_formid());
        }
        return $x;
    }

    /** @return list<PaperOption> */
    static function missing_required_fields(PaperInfo $prow) {
        $missing = [];
        foreach ($prow->form_fields() as $o) {
            if ($o->test_exists($prow)
                && $o->test_required($prow)
                && !$prow->option_present($o))
                $missing[] = $o;
        }
        return $missing;
    }

    private function _edit_message_existing_paper() {
        $is_author = $this->prow->has_author($this->user);
        if (!$is_author) {
            if ($this->conf->allow_final_versions()
                && $this->prow->outcome_sign > 0
                && !$this->prow->can_author_view_decision()) {
                $this->_main_message(1, "<5>This {$this->conf->snouns[0]} has been accepted, but its authors can’t see that yet. Once decisions are visible, the system will allow accepted authors to upload final versions.");
            } else if (!$this->prow->author_user()->can_edit_paper($this->prow)) {
                $this->_main_message(MessageSet::MARKED_NOTE, "<5>Authors cannot edit this {$this->conf->snouns[0]} now, but as an administrator you can still make changes.");
            }
        }

        $viewable_decision = $this->prow->viewable_decision($this->user);
        if ($viewable_decision->sign < 0) {
            $this->_main_message(1, "<5>This {$this->conf->snouns[0]} was not accepted.");
        } else if ($this->prow->timeWithdrawn > 0) {
            $this->_edit_message_withdrawn($is_author);
        } else if ($this->prow->timeSubmitted <= 0) {
            $this->_edit_message_not_submitted($is_author);
        } else {
            $this->_edit_message_submitted($viewable_decision, $is_author);
        }

        if ($this->user->can_edit_paper($this->prow)
            && ($v = $this->conf->_i("submit"))) {
            if (!Ftext::is_ftext($v)) {
                $v = "<5>{$v}";
            }
            $this->_main_message(0, $v);
        }

        if ($this->edit_status->has_message()
            && $this->edit_mode > 1) {
            $fields = [];
            $maxps = 0;
            foreach ($this->prow->form_fields() as $o) {
                if ($this->user->can_edit_option($this->prow, $o)
                    && ($ps = $this->adjusted_status_at($o->formid)) !== 0) {
                    $fields[] = $o;
                    $maxps = MessageSet::combine_status($maxps, $ps);
                }
            }
            if (!empty($fields)) {
                $this->_main_message($maxps, $this->conf->_c("paper_edit", "<5>Please check {:list} for potential issues.", self::field_title_links($fields, "edit_title")));
            }
        }
    }

    private function _print_edit_messages($include_required) {
        if (!$this->prow->paperId) {
            $this->_edit_message_new_paper();
        } else {
            $this->_edit_message_existing_paper();
        }
        if ($include_required && !$this->quit) {
            foreach ($this->prow->form_fields() as $o) {
                if ($o->required) {
                    $this->_main_message(0, '<5><span class="field-required-explanation">* Required</span>');
                    break;
                }
            }
        }
        if (($t = $this->messages_at(":main")) !== "") {
            echo '<div class="pge">', $t, '</div>';
        }
    }

    private function _save_name() {
        if (!$this->is_ready(false)) {
            return "Save draft";
        } else if ($this->prow->timeSubmitted > 0) {
            return "Save and resubmit";
        }
        return "Save and submit";
    }

    private function _collect_actions() {
        // Withdrawn papers can be revived
        if ($this->prow->timeWithdrawn > 0) {
            $revivable = $this->prow->submission_round()->time_submit(true);
            if ($revivable) {
                return [Ht::submit("revive", "Revive {$this->conf->snouns[0]}", ["class" => "btn-primary"])];
            } else if ($this->admin) {
                return [[Ht::button("Revive {$this->conf->snouns[0]}", ["class" => "ui js-override-deadlines", "data-override-text" => "The " . $this->conf->hotlink("deadline", "deadlines") . " for reviving withdrawn {$this->conf->snouns[1]} has passed. Are you sure you want to override it?", "data-override-submit" => "revive"]), "(admin only)"]];
            }
            return [];
        }

        $buttons = [];
        $want_override = false;

        if ($this->mode === "edit") {
            // check whether author can save (we know we can save)
            $whyNot = $this->prow->author_user()->perm_edit_paper($this->prow);
            // produce button
            $save_name = $this->_save_name();
            if (!$whyNot) {
                $buttons[] = [Ht::submit("update", $save_name, ["class" => "btn-primary js-savepaper uic js-mark-submit"]), ""];
            } else if ($this->admin) {
                $revWhyNot = $whyNot->filter(["deadline", "frozen", "sclass"])->set("expand", true)->set("confirmOverride", true);
                $buttons[] = [Ht::button($save_name, ["class" => "btn-primary js-savepaper ui js-override-deadlines", "data-override-text" => $revWhyNot->unparse_html(), "data-override-submit" => "update"]), "(admin only)"];
            } else if (isset($whyNot["frozen"])
                       && $this->prow->author_user()->can_finalize_paper($this->prow)) {
                $buttons[] = Ht::submit("update", $save_name, ["class" => "js-savepaper uic js-mark-submit"]);
            } else if ($this->prow->paperId) {
                $buttons[] = Ht::submit("updatecontacts", "Save changes", ["class" => "js-savepaper btn-primary uic js-mark-submit"]);
            }
            if (!empty($buttons)) {
                $buttons[] = Ht::submit("cancel", "Cancel", ["class" => "uic js-mark-submit"]);
                $buttons[] = "";
            }
            $want_override = $whyNot && !$this->admin;
        }

        // withdraw button
        if ($this->prow->paperId
            && $this->user->can_withdraw_paper($this->prow, true)) {
            $args = ["class" => "ui js-withdraw"];
            if ($this->user->can_withdraw_paper($this->prow, !$this->admin)) {
                $args["data-withdrawable"] = "true";
            }
            if (($this->admin && !$this->prow->has_author($this->user))
                || $this->prow->submission_round()->time_submit(true)) {
                $args["data-revivable"] = "true";
            }
            if ($this->prow->timeSubmitted > 0) {
                $args["data-submitted"] = "true";
            }
            $clearf = [];
            foreach ($this->prow->form_fields() as $o) {
                if ($o->reset_on_withdraw()
                    && $o->test_exists($this->prow)
                    && ($ov = $this->prow->option($o))
                    && $ov->value_count() > 0)
                    $clearf[] = $o->edit_title($this->prow);
            }
            if (!empty($clearf)) {
                $args["data-clear-fields"] = commajoin($clearf);
            }
            $b = Ht::button("Withdraw", $args);
            if ($this->admin
                && !$this->prow->author_user()->can_withdraw_paper($this->prow)) {
                $b = [$b, "(admin only)"];
            }
            $buttons[] = $b;
        } else if ($this->user->withdrawal_cutoff_blocks_paper($this->prow)) {
            $tooltip = "Author withdrawal is currently disabled. "
                . "Please contact the Program Chairs if you wish to withdraw this paper.";
            // The wrapper remains hoverable when the button is disabled.
            $buttons[] = '<span class="need-tooltip" tabindex="0" data-tooltip="'
                . htmlspecialchars($tooltip, ENT_QUOTES, "UTF-8") . '">'
                . Ht::button("Withdraw", ["disabled" => true]) . '</span>';
        }

        return $buttons;
    }

    private function print_actions() {
        if ($this->admin) {
            $v = (string) $this->qreq["status:notify_reason"];
            echo '<div class="checki"><label><span class="checkc">', Ht::checkbox("status:notify", 1, true, ["class" => "ignore-diff"]), "</span>",
                "Email authors, including:</label> ",
                Ht::entry("status:notify_reason", $v, ["size" => 30, "placeholder" => "Optional explanation", "class" => "ignore-diff js-autosubmit", "aria-label" => "Explanation for update"]),
                "</div>";
        }

        $buttons = $this->_collect_actions();
        if ($this->admin && $this->prow->paperId) {
            $buttons[] = [Ht::button("Delete", ["class" => "ui js-delete-paper"]), "(admin only)"];
        }
        echo Ht::actions($buttons, ["class" => "aab aabig"]);
    }


    // Functions for overall paper table viewing

    /** Return the page components, with this object installed as their
     * `PaperTable` callable. (A page has one `PaperTable`. Tables that never
     * use page components, such as settings previews, never install
     * themselves.)
     * @return ComponentSet */
    private function page_components() {
        $cs = $this->conf->page_components($this->user, $this->qreq);
        if (!$this->_page_callable) {
            $cs->set_callable("PaperTable", $this);
            $this->_page_callable = true;
        }
        return $cs;
    }

    /** Print the sidebar. Its items are the `paper/sidebar` page components
     * (see `etc/pages.json`), so plugins can remove items (with
     * `"order": false`) or add their own. Print functions are called with
     * the viewer, request, component set, and this `PaperTable`; one named
     * `*PaperTable::method` calls a method of this object. */
    function _papstrip() {
        $cs = $this->page_components();
        $cs->enter()->set_context_args($this->user, $this->qreq, $cs, $this);
        foreach ($cs->members("paper/sidebar", "print_function") as $gj) {
            $cs->call_function($gj, $gj->print_function, $gj);
        }
        $cs->leave();
    }

    /** Return the ID of the heading of sidebar section `$psid`, for use in
     * `aria-labelledby`.
     * @param string $psid
     * @return string */
    static function ps_label_id($psid) {
        return "s-{$psid}:label";
    }

    /** Print a sidebar section, as a `paper/sidebar` component might.
     * `$psid` identifies it (its element ID is `s-{$psid}`), `$title_html` is
     * its caption, and `$body_html` its content.
     * @param string $psid
     * @param string $title_html
     * @param string $body_html */
    function print_ps_section($psid, $title_html, $body_html) {
        $this->_ps_start($psid);
        echo $this->papt($title_html, ["type" => "ps"]), $body_html, "</div>\n";
    }

    function print_ps_manager() {
        if (($this->prow->managerContactId > 0
             || ($this->user->privChair && $this->mode === "assign"))
            && $this->user->can_view_manager($this->prow)) {
            $this->_print_ps_lead_shepherd("manager", "Paper administrator");
        }
    }

    function print_ps_tag_votes() {
        foreach ($this->conf->tags()->sorted_entries_having(TagInfo::TF_APPROVAL | TagInfo::TF_ALLOTMENT | TagInfo::TF_RANK) as $t) {
            if ($this->user->can_edit_tag($this->prow, "~{$t->tag}", null, 0)) {
                if ($t->is(TagInfo::TF_APPROVAL)) {
                    $this->papstrip_approval($t);
                } else if ($t->is(TagInfo::TF_ALLOTMENT)) {
                    $this->papstrip_allotment($t, $t->allotment);
                } else if ($t->is(TagInfo::TF_RANK)) {
                    $this->papstrip_rank($t);
                }
            }
        }
    }

    function print_ps_pc_conflicts() {
        if (!$this->user->can_view_conflicts($this->prow)
            || $this->edit_mode !== 0
            || !$this->prow->paperId) {
            return;
        }

        $pcconf = [];
        $pcm = $this->conf->viewable_pc_members($this->user);
        foreach ($this->prow->conflict_list() as $cu) {
            if (!$cu->user // XXX should never happen
                || !($pc = $pcm[$cu->contactId] ?? null)
                || !Conflict::is_conflicted($cu->conflictType)) {
                continue;
            }
            $h = $this->user->reviewer_extended_html_for($pc);
            $pcconf[$pc->pc_index] = "<li class=\"odname\">{$h}</li>";
        }
        if (empty($pcconf)) {
            $pcconf[] = '<li class="od">None</li>';
        }
        ksort($pcconf);
        $option = $this->conf->option_by_id(PaperOption::PCCONFID);
        $this->_ps_start_expandable("pcconf", !$this->allow_folds, [
            "data-fold-storage" => "-p.pcconf", "class" => "need-fold-storage fold-storage-hidden"
        ]);
        echo $this->papt($option->title_html(), [
                "type" => "ps", "fold" => "x", "open" => !$this->allow_folds,
                "aria-controls" => "s-pcconf:body"
            ]),
            '<ul id="s-pcconf:body" class="x namelist-columns">',
            Ht::unstash_script("hotcrp.fold_storage.call(\$\$(\"s-pcconf\"))"),
            join("", $pcconf),
            "</ul></div>\n";
    }

    function print_ps_collaborators() {
        if (!$this->conf->setting("sub_collab")
            || !$this->user->allow_view_authors($this->prow)
            || $this->edit_mode !== 0
            || !$this->prow->collaborators
            || strcasecmp(trim($this->prow->collaborators), "None") == 0) {
            return;
        }
        $data = $this->highlight($this->prow->collaborators(), "co", $match);
        $option = $this->conf->option_by_id(PaperOption::COLLABORATORSID);
        $this->_ps_start_expandable("collaborators", true, [
            "data-fold-storage" => "-p.collaborators",
            "class" => "need-fold-storage fold-storage-hidden",
            "hidden" => $this->_allow_collapse["anonau"] ?? false
        ]);
        echo $this->papt($option->title_html(), [
                "type" => "ps", "fold" => "x", "open" => true,
                "aria-controls" => "s-collaborators:body"
            ]),
            '<ul id="s-collaborators:body" class="x namelist-columns">',
            Ht::unstash_script("hotcrp.fold_storage.call(\$\$(\"s-collaborators\"))");
        foreach (explode("\n", $data) as $line) {
            echo '<li class="od">', $line, '</li>';
        }
        echo "</ul></div>\n";
    }

    function print_ps_decision() {
        if (!$this->user->can_set_decision($this->prow)) {
            return;
        }
        $this->_ps_start_expandable("decision", false, [
            "class" => "need-paper-select-api ui-fold js-fold-focus"
        ]);
        echo $this->papt("Decision", [
                "type" => "ps", "fold" => "x",
                "aria-controls" => "f-decision"
            ]),
            '<p class="odname js-psedit-result ifnx">',
            $this->prow->decision()->name_as(5),
            "</p><form id=\"f-decision\" class=\"ui-submit uin\" hidden>";
        $opts = [];
        foreach ($this->conf->decision_set() as $dec) {
            $opts[$dec->id] = $dec->name;
        }
        echo Ht::select("decision", $opts,
                        (string) $this->prow->outcome,
                        ["class" => "w-99 want-focus", "aria-label" => "Decision"]),
            "</form></div>\n";
    }

    function print_ps_lead() {
        if ($this->user->can_view_lead($this->prow)) {
            $this->_print_ps_lead_shepherd("lead", "Discussion lead");
        }
    }

    function print_ps_shepherd() {
        if ($this->user->can_view_shepherd($this->prow)) {
            $this->_print_ps_lead_shepherd("shepherd", "Shepherd");
        }
    }

    function print_ps_review_preference() {
        if (!$this->user->is_pc_member()
            || !$this->user->pc_assignable($this->prow)) {
            return;
        }
        $pf = $this->prow->preference($this->user);
        $editable = $this->user->can_edit_preference_for($this->prow, $this->user);
        if (!$editable && !$pf->exists()) {
            return;
        }

        $this->_ps_start("revpref");
        echo $this->papt($editable ? Ht::label("Review preference", "k-revpref") : "Review preference",
                ["type" => "ps"]);
        if ($editable) {
            $rp = $pf->exists() ? $pf->unparse() : "";
            echo "<form class=\"ui\"><input id=\"k-revpref\" type=\"text\" name=\"revpref{$this->prow->paperId}\" size=\"4\" value=\"{$rp}\" class=\"revpref want-focus want-select\"></form>";
            Ht::stash_script("hotcrp.add_preference_ajax(\"#k-revpref\",true);hotcrp.shortcut(\"k-revpref\").add()");
        } else {
            echo "<p class=\"odname\">", htmlspecialchars($pf->unparse_fancy()), "</p>";
        }
        echo "</div>\n";
    }

    /** @param string $text
     * @param string $imgfile
     * @param string $url
     * @param bool $active
     * @param bool $nondisabled
     * @return string */
    private function _mode_nav_link($text, $imgfile, $url, $active, $nondisabled) {
        $url = Ht::escape_attr($url);
        $class1 = $active ? " active\" aria-current=\"page" : "";
        $hl = $active ? " class=\"x\"" : "";
        $img = Ht::img($imgfile, "", "papmodeimg");
        if ($nondisabled) {
            return "<li class=\"papmode{$class1}\"><a href=\"{$url}\" class=\"noul\">{$img} <u{$hl}>{$text}</u></a></li>";
        }
        return "<li class=\"papmode{$class1}\"><a href=\"{$url}\" class=\"noul dim ui js-confirm-override-conflict\">{$img} <u class=\"x\">{$text}</u></a></li>";
    }

    /** @return string */
    private function _mode_nav() {
        $tx = [];
        if (($allow = $this->allow_edit()) || $this->allow_admin) {
            $arg = ["m" => "edit", "p" => $this->prow->paperId];
            if (!$allow
                && $this->mode !== "edit"
                && !$this->user->can_edit_paper($this->prow)
                && !$this->prow->has_author($this->user)) {
                $arg["forceShow"] = 1;
            }
            $tx[] = $this->_mode_nav_link(
                "Edit", "edit48.svg", $this->conf->hoturl("paper", $arg),
                $this->mode === "edit", $allow || isset($arg["forceShow"])
            );
        }
        if (($allow = $this->allow_review()) || $this->allow_admin) {
            $arg = ["p" => $this->prow->paperId];
            if (!$allow) {
                $arg["forceShow"] = 1;
            }
            $tx[] = $this->_mode_nav_link(
                "Review", "review48.svg", $this->conf->hoturl("review", $arg),
                $this->mode === "re" && (!$this->editrrow || $this->user->is_my_review($this->editrrow)), $allow
            );
        }
        if (($allow = $this->allow_assign()) || $this->allow_admin) {
            $name = $this->allow_admin ? "Assign" : "Invite";
            $arg = ["p" => $this->prow->paperId];
            if (!$allow) {
                $arg["forceShow"] = 1;
            }
            $tx[] = $this->_mode_nav_link(
                $name, "assign48.svg", $this->conf->hoturl("assign", $arg),
                $this->mode === "assign", $allow
            );
        }
        if (!empty($tx)
            || $this->qreq->page() !== "paper"
            || ($this->mode !== "p" && $this->prow->paperId > 0)) {
            array_unshift($tx, $this->_mode_nav_link(
                "Main", "view48.svg",
                $this->prow->hoturl(["m" => $this->paper_page_prefers_edit_mode() ? "main" : null]),
                $this->mode === "p" && $this->qreq->page() === "paper", true
            ));
        }
        if (empty($tx)) {
            return "";
        }
        return '<nav class="submission-modes" aria-label="View mode"><ul>' . join("", $tx) . '</ul></nav>';
    }

    static private function _print_clickthrough($ctype) {
        $data = Conf::$main->_i5("clickthrough_{$ctype}");
        $buttons = [Ht::submit("Agree", ["class" => "btnbig btn-success ui js-clickthrough"])];
        echo Ht::form("", ["class" => "ui"]), '<div>', $data,
            Ht::hidden("clickthrough_type", $ctype),
            Ht::hidden("clickthrough_id", sha1($data)),
            Ht::hidden("clickthrough_time", Conf::$now),
            Ht::actions($buttons, ["class" => "aab aabig aabr"]), "</div></form>";
    }

    static function print_review_clickthrough() {
        echo '<div class="pcard s-review revcard js-clickthrough-terms"><div class="revcard-head"><h2>Reviewing terms</h2></div><div class="revcard-body">', Ht::msg("You must agree to these terms before you can save reviews.", 2);
        self::_print_clickthrough("review");
        echo "</div></div>";
    }

    private function _print_editable_form() {
        $form_url = [
            "p" => $this->prow->paperId ? : "new", "m" => "edit"
        ];
        $sr = $this->prow->submission_round();
        if (!$sr->unnamed) {
            $form_url["sclass"] = $sr->tag;
        }
        // This is normally added automatically, but isn't for new papers
        if ($this->user->is_override_conflict()) {
            $form_url["forceShow"] = 1;
        }
        $form_js = [
            "id" => "f-paper",
            "data-pid" => $this->prow->paperId ? : "new",
            "name" => base64_encode(random_bytes(8)), // prevent FF from incorrectly autofilling on reload
            "class" => "need-unload-protection need-diff-check ui-submit js-submit-paper",
            "data-differs-toggle" => "paper-alert"
        ];
        if ($this->ready_state() !== 0) {
            $form_js["data-autoready-condition"] = json_encode_browser($this->_ready_condition);
        }
        if ($this->prow->timeSubmitted > 0) {
            $form_js["data-submitted"] = $this->prow->timeSubmitted;
        }
        if ($this->prow->paperId && $this->edit_mode === 1) {
            $form_js["data-limited-edit"] = /* XXX backward compat */ $form_js["data-contacts-only"] = true;
        }
        if ($this->useRequest) {
            $form_js["class"] .= " differs";
            if ($this->adjusted_status_at("status:if_unmodified_since")) {
                $form_js["class"] .= " need-highlight-differences";
            }
        }
        echo $this->conf->hotform("=paper", $form_url, $form_js);
        Ht::stash_script('$(hotcrp.load_editable_paper)');
    }

    private function _print_editable_fields() {
        $fr = (new FieldRender(FieldRender::CFHTML | FieldRender::CFFORM | FieldRender::CFVERBOSE))->set_table($this);
        $state_ok = $this->edit_mode !== 1
            || $this->user->perm_edit_paper_state($this->prow) === null;
        foreach ($this->prow->form_fields() as $o) {
            if (!$this->user->allow_view_option($this->prow, $o)) {
                continue;
            }
            $ov = $this->prow->force_option($o);
            if (!$this->user->can_edit_option($this->prow, $o)
                || ($this->edit_mode === 1
                    && $o->id !== PaperOption::CONTACTSID
                    && (!$state_ok || !$o->deadline_exempt()))) {
                $fr->clear();
                $o->render($fr, $ov);
                if ($fr->is_empty()) {
                    $o->print_web_edit_hidden($this, $ov);
                    continue;
                }
                $this->print_editable_option_papt($o, null, ["for" => false, "input" => false]);
                $o->print_web_edit_hidden($this, $ov);
                $klass = $fr->value_long ? "papev w-text" : "papev"; // XXX too one-weird-trick
                echo $fr->value_html($klass), "</div>";
                continue;
            }
            $reqov = $ov;
            if ($this->useRequest
                && ($this->qreq["has_{$o->formid}"] || isset($this->qreq[$o->formid]))
                && ($xov = $o->parse_qreq($this->prow, $this->qreq))) {
                $reqov = $xov;
            }
            $o->print_web_edit($this, $ov, $reqov);
        }
    }

    private function _print_editable_body() {
        $overrides = $this->user->add_overrides(Contact::OVERRIDE_EDIT_CONDITIONS);
        $this->_print_editable_form();
        $sr = $this->prow->submission_round();
        echo '<div class="pedcard-head"><h2><span class="pedcard-header-name">',
            $this->conf->_c5("paper_edit", $this->prow->paperId ? "<0>Edit {sclass} {submission}" : "<0>New {sclass} {submission}", new FmtArg("sclass", $sr->label, 0), new FmtArg("draft", $this->prow->timeSubmitted <= 0)),
            '</span></h2></div>';

        $this->_print_pre_status_feedback();
        $this->_print_edit_messages(true);

        if (!$this->quit) {
            $this->_print_editable_fields();
            $this->print_editable_complete();
            $this->print_actions();
        }

        echo "</form>";
        $this->user->set_overrides($overrides);
    }

    function print_paper_info() {
        if ($this->prow->paperId) {
            $this->_papstrip();
        }
        if ($this->npapstrip) {
            Ht::stash_script("hotcrp.load_paper_sidebar()");
            echo '</div></section>';
        } else {
            echo $this->_paper_article_open(),
                '<div class="pcard-left pcard-left-nostrip">';
        }
        echo '<nav class="s-psl-nav need-banner-offset" aria-label="';
        if ($this->mode === "re") {
            echo 'Review fields';
        } else if ($this->mode === "edit") {
            echo 'Submission fields';
        } else {
            echo 'Reviews and comments';
        }
        echo '"><div class="pslcard-home">';
        $viewable_tags = $this->prow->viewable_tags($this->user);
        if ($viewable_tags || $this->user->can_view_tags($this->prow)) {
            $color = $this->prow->conf->tags()->color_classes($viewable_tags);
            echo '<span class="pslcard-home-tag js-tag-classes taghh',
                ($color ? " {$color}" : ""), '">';
            $close = '</span>';
        } else {
            $close = '';
        }
        echo '<a href="#top" class="q"><span class="header-site-name">',
            htmlspecialchars($this->conf->short_name), '</span> ';
        if ($this->prow->paperId <= 0) {
            $sr = $this->prow->submission_round();
            echo $this->conf->_c5("paper_edit", "<0>new {sclass} {submission}", new FmtArg("sclass", $sr->label, 0));
        } else if ($this->mode !== "re") {
            echo "#", $this->prow->paperId;
        } else if ($this->editrrow && $this->editrrow->reviewOrdinal) {
            echo "#", $this->editrrow->unparse_ordinal_id();
        } else {
            echo "#", $this->prow->paperId, " review";
        }
        echo '</a>', $close, '</div><ul class="s-psl"></ul></nav></div>';

        if ($this->allow_admin && $this->prow->paperId > 0) {
            if (!$this->admin) {
                echo '<div class="pcard notecard override-conflict off"><p class="sd">',
                    $this->conf->selflink("🔒&nbsp;<u>Override conflict</u>", $this->qreq, ["forceShow" => 1], ["class" => "noul"]),
                    ' for administrator view</p></div>';
            } else if ($this->user->is_override_conflict()
                       && $this->prow->has_conflict($this->user)) {
                $unprivurl = $this->mode === "assign"
                    ? $this->conf->hoturl("paper", ["p" => $this->prow->paperId, "forceShow" => null])
                    : $this->conf->selfurl($this->qreq, ["forceShow" => null]);
                echo '<div class="pcard notecard override-conflict on"><p class="sd">',
                    "🔓 You are using administrator privilege to override your conflict with this {$this->conf->snouns[0]}. ",
                    Ht::link("<u>Unprivileged view</u>", $unprivurl, ["class" => "noul ibw"]),
                    '</p></div>';
            }
        }

        echo '<div class="pcard papcard">';
        $this->conf->report_saved_messages();
        if ($this->edit_mode === 2 && !$this->user->can_clickthrough("submit")) {
            echo '<div id="foldpaper js-clickthrough-container">',
                '<div class="js-clickthrough-terms">',
                '<h2>Submission terms</h2>',
                Ht::msg("You must agree to these terms to register a submission.", 2);
            self::_print_clickthrough("submit");
            echo '</div><div class="need-clickthrough-show hidden">';
            $this->_print_editable_body();
            echo '</div></div>';
        } else if ($this->edit_mode > 0 || $this->prow->paperId <= 0) {
            echo '<div id="foldpaper">';
            $this->_print_editable_body();
            echo '</div>';
        } else {
            $this->_print_normal_body();
        }
        echo '</div>';

        if ($this->edit_mode === 0
            && $this->mode !== "edit"
            && $this->user->act_author_view($this->prow)
            && !$this->user->contactId) {
            echo '<div class="pcard notecard"><p class="sd">',
                "To edit this {$this->conf->snouns[0]}, ", $this->conf->hotlink("sign in using your email and password", "signin"), ".",
                '</p></div>';
        }

        Ht::stash_script("hotcrp.shortcut().add()");
    }

    private function _paptabSepContaining($t) {
        if ($t !== "") {
            echo '<div class="pcard notecard"><p class="sd">', $t, '</p></div>';
        }
    }

    /** @return string */
    function review_table() {
        $user = $this->user;
        $prow = $this->prow;
        $conf = $prow->conf;
        $subrev = [];
        $allow_actas = $user->privChair && $user->allow_admin($prow);
        $hideUnviewable = (!$this->admin && $user->is_conflict_view($prow))
            || (!$user->act_pc($prow) && ($conf->setting("viewrev_ext") ?? 0) < 0);
        $show_ratings = $user->can_view_review_ratings($prow);
        $want_scores = !in_array($this->mode, ["assign", "edit", "re"], true);
        $want_requested_by = false;
        $score_header = array_map(function ($x) { return ""; },
                                  $conf->review_form()->forder);
        $last_pc_reviewer = -1;

        // actual rows
        foreach ($this->all_rrows as $rr) {
            $canView = $user->can_view_review($prow, $rr);

            // skip unsubmitted reviews;
            // assign page lists actionable reviews separately
            if (!$canView && $rr->is_ghost()) {
                continue;
            }
            if (!$canView && $hideUnviewable) {
                $last_pc_reviewer = -1;
                continue;
            }

            $tclass = "";
            $isdelegate = $rr->is_subreview() && $rr->requestedBy === $last_pc_reviewer;
            if ($rr->reviewStatus < ReviewInfo::RS_COMPLETED && $isdelegate) {
                $tclass .= ($tclass ? " " : "") . "rldraft";
            }
            if ($rr->reviewType >= REVIEW_PC) {
                $last_pc_reviewer = +$rr->contactId;
            }

            // review ID
            $id = $rr->status_title(true);
            if ($rr->reviewOrdinal && !$isdelegate) {
                $id .= " #" . $rr->unparse_ordinal_id();
            }
            if ($rr->reviewStatus < ReviewInfo::RS_APPROVED
                && !$rr->is_ghost()) {
                $d = $rr->status_description();
                if ($d === "draft") {
                    $id = "Draft " . $id;
                } else {
                    $id .= " (" . $d . ")";
                }
            }
            $rlink = $rr->unparse_ordinal_id();

            $t = '<td class="rl nw">';
            if (!$canView
               || ($rr->reviewStatus < ReviewInfo::RS_DRAFTED && !$user->can_edit_review($prow, $rr))) {
                $t .= $id;
            } else {
                if ((!$this->can_view_reviews
                     || $rr->reviewStatus < ReviewInfo::RS_APPROVED)
                    && $user->can_edit_review($prow, $rr)) {
                    $link = $prow->reviewurl(["r" => $rlink]);
                } else if ($this->qreq->page() === "paper") {
                    $link = "#r{$rlink}";
                } else {
                    $link = $prow->hoturl(["#" => "r{$rlink}"]);
                }
                $t .= Ht::link($id, $link);
                if ($show_ratings
                    && $user->can_view_review_ratings($prow, $rr)
                    && ($ratings = $rr->ratings())) {
                    $all = 0;
                    foreach ($ratings as $r) {
                        $all |= $r;
                    }
                    if ($all & 126) {
                        $t .= " &#x2691;";
                    } else if ($all & 1) {
                        $t .= " &#x2690;";
                    }
                }
            }
            $t .= '</td>';

            // primary/secondary glyph
            $rtype = "";
            if ($rr->reviewType > 0 && $user->can_view_review_meta($prow, $rr)) {
                $rtype = $rr->icon_h() . $rr->round_h();
            }

            // reviewer identity
            $showtoken = $rr->reviewToken && $user->can_edit_review($prow, $rr);
            if (!$user->can_view_review_identity($prow, $rr)) {
                $t .= $rtype ? "<td class=\"rl\">{$rtype}</td>" : '<td></td>';
            } else {
                $reviewer = $rr->reviewer();
                if ($showtoken && Contact::is_anonymous_email($reviewer->email)) {
                    $n = "[Token " . encode_token($rr->reviewToken) . "]";
                    if ($user->is_my_review($rr)) {
                        $n = "<span class=\"my-mention\" title=\"You have this review token\">{$n}</span>";
                    }
                } else {
                    $n = $user->reviewer_extended_html_for($rr);
                }
                if ($allow_actas) {
                    $n .= $this->qreq->actas_link_for($reviewer, " ");
                }
                $rtypex = $rtype ? " {$rtype}" : "";
                $t .= "<td class=\"rl\">{$n}{$rtypex}</td>";
            }

            // requester
            if ($this->mode === "assign") {
                if ($rr->reviewType < REVIEW_SECONDARY
                    && !$showtoken
                    && $rr->requestedBy
                    && $rr->requestedBy !== $rr->contactId
                    && $user->can_view_review_requester($prow, $rr)) {
                    $t .= '<td class="rl small">requested by ';
                    if ($rr->requestedBy === $user->contactId) {
                        $t .= "you";
                    } else {
                        $t .= $user->reviewer_html_for($rr->requestedBy);
                    }
                    $t .= '</td>';
                    $want_requested_by = true;
                } else {
                    $t .= '<td></td>';
                }
            }

            // scores
            $scores = [];
            if ($canView
                && ($want_scores || ($user->is_owned_review($prow, $rr) && $this->mode === "re"))) {
                $view_score = $user->view_score_bound($prow, $rr);
                foreach ($conf->review_form()->forder as $f) {
                    if ($f->view_score > $view_score
                        && ($fv = $rr->fval($f)) !== null
                        && ($fh = $f->unparse_span_html($fv)) !== "") {
                        if ($score_header[$f->short_id] === "") {
                            $score_header[$f->short_id] = '<th class="rlscore">' . $f->web_abbreviation() . "</th>";
                        }
                        $scores[$f->short_id] = '<td class="rlscore need-tooltip" data-rf="' . $f->uid() . "\" data-tooltip-info=\"rf-score\">{$fh}</td>";
                    }
                }
            }

            // affix
            $subrev[] = [$tclass, $t, $scores];
        }

        // completion
        if (empty($subrev)) {
            return "";
        }

        if ($want_requested_by) {
            array_unshift($score_header, '<th class="rl"></th>');
        }
        $score_header_text = join("", $score_header);
        $t = "<div class=\"reinfotable-container demargin\"><div class=\"reinfotable remargin-left remargin-right relative\"><table class=\"reviewers nw";
        if ($score_header_text) {
            $t .= " has-scores";
        }
        $t .= "\">";
        $nscores = 0;
        if ($score_header_text) {
            foreach ($score_header as $x) {
                $nscores += $x !== "" ? 1 : 0;
            }
            $t .= '<thead><tr><th colspan="2"></th>';
            if ($this->mode === "assign" && !$want_requested_by) {
                $t .= '<th></th>';
            }
            $t .= $score_header_text . "</tr></thead>";
        }
        $t .= '<tbody>';
        foreach ($subrev as $r) {
            $t .= '<tr class="rl' . ($r[0] ? " {$r[0]}" : "") . '">' . $r[1];
            if ($r[2] ?? null) {
                foreach ($score_header as $fid => $header_needed) {
                    if ($header_needed !== "") {
                        $x = $r[2][$fid] ?? null;
                        $t .= $x ? : "<td class=\"rlscore rs_$fid\"></td>";
                    }
                }
            } else if ($nscores > 0) {
                $t .= '<td colspan="' . $nscores . '"></td>';
            }
            $t .= "</tr>";
        }
        return $t . "</tbody></table></div></div>\n";
    }

    /** @return string */
    private function _review_links() {
        $prow = $this->prow;
        $author_view = $this->user->act_author_view($prow);
        $any_comments = false;

        $nvisible = 0;
        $myrr = null;
        foreach ($this->all_rrows as $rr) {
            if ($this->user->can_view_review($prow, $rr)) {
                $nvisible++;
            }
            if ($rr->contactId == $this->user->contactId
                || (!$myrr && $this->user->is_my_review($rr))) {
                $myrr = $rr;
            }
        }

        // comments
        $pret = "";
        if ($this->mycrows
            && $this->mode !== "edit") {
            $tagger = new Tagger($this->user);
            $viewable_crows = [];
            foreach ($this->mycrows as $cr) {
                if ($this->user->can_view_comment($cr->prow, $cr)) {
                    $viewable_crows[] = $cr;
                }
            }
            $cxs = CommentInfo::group_by_identity($viewable_crows, $this->user, true);
            if (!empty($cxs)) {
                $count = array_reduce($cxs, function ($n, $cx) { return $n + $cx[1]; }, 0);
                $cnames = array_map(function ($cx) {
                    $tclass = "cmtlink";
                    if (($tags = $cx[0]->viewable_tags($this->user))
                        && ($color = $cx[0]->conf->tags()->color_classes($tags))) {
                        $tclass .= " {$color} taghh";
                    }
                    $cid = $cx[0]->unparse_html_id();
                    return "<span class=\"nb\"><a class=\"{$tclass} track\" href=\"#{$cid}\">"
                        . $cx[0]->unparse_commenter_html($this->user)
                        . "</a>"
                        . ($cx[1] > 1 ? " ({$cx[1]})" : "")
                        . $cx[2] . "</span>";
                }, $cxs);
                $first_cid = $cxs[0][0]->unparse_html_id();
                $pret = '<div class="revnotes"><a class="track" href="#' . $first_cid . '"><strong>'
                    . plural($count, "Comment") . '</strong></a>: '
                    . join(" ", $cnames) . '</div>';
                $any_comments = true;
            }
        }

        $t = [];
        $dlimgjs = ["class" => "dlimg", "width" => 24, "height" => 24];

        // see all reviews
        $this->allreviewslink = false;
        if (($nvisible > 1 || ($nvisible > 0 && !$myrr))
            && $this->mode !== "p") {
            $this->allreviewslink = true;
            $t[] = Ht::link(Ht::img("view48.svg", "[All reviews]", $dlimgjs) . "&nbsp;<u>All reviews</u>", $prow->hoturl([]), ["class" => "noul revlink"]);
        }

        // edit paper
        if ($this->mode !== "edit"
            && $prow->has_author($this->user)
            && !$this->user->is_admin($prow)) {
            $es = $this->conf->_c5("paper_edit", "<0>Edit {submission}");
            $t[] = Ht::link(Ht::img("edit48.svg", "[Edit]", $dlimgjs) . "&nbsp;<u><strong>{$es}</strong></u>", $prow->hoturl(["m" => "edit"]), ["class" => "noul revlink"]);
        }

        // edit review
        if ($this->mode === "re"
            || ($this->mode === "assign" && !empty($t))
            || !$prow) {
            /* no link */;
        } else if ($myrr) {
            $a = '<a href="' . Ht::escape_attr($prow->reviewurl(["r" => $myrr->unparse_ordinal_id()])) . '" class="noul revlink">';
            if ($this->user->can_edit_review($prow, $myrr)) {
                $x = Ht::img("review48.svg", "[Edit review]", $dlimgjs) . "&nbsp;<u><b>Edit your review</b></u>";
            } else {
                $x = Ht::img("review48.svg", "[Your review]", $dlimgjs) . "&nbsp;<u><b>Your review</b></u>";
            }
            $t[] = Ht::link($x, $prow->reviewurl(["r" => $myrr->unparse_ordinal_id()]), ["class" => "noul revlink"]);
        } else if ($this->user->can_edit_some_review($prow)) {
            $t[] = Ht::link(Ht::img("review48.svg", "[Write review]", $dlimgjs) . "&nbsp;<u><b>Write review</b></u>", $prow->reviewurl(["m" => "re"]), ["class" => "noul revlink"]);
        }

        // review assignments
        if ($this->mode !== "assign"
            && $this->mode !== "edit"
            && $this->user->can_request_review($prow, null, true)) {
            $t[] = Ht::link(Ht::img("assign48.svg", "[Assign]", $dlimgjs) . "&nbsp;<u>" . ($this->admin ? "Assign reviews" : "External reviews") . "</u>", $this->conf->hoturl("assign", ["p" => $prow->paperId]), ["class" => "noul revlink"]);
        }

        // new comment
        $nocmt = in_array($this->mode, ["assign", "contact", "edit", "re"], true);
        if (!$this->allreviewslink
            && !$nocmt
            && $this->user->new_comment_flags($prow) !== 0) {
            $img = Ht::img("comment48.svg", "[Add comment]", $dlimgjs);
            $t[] = "<a class=\"uic js-edit-comment noul revlink\" href=\"#cnew\">{$img} <u>Add comment</u></a>";
            $any_comments = true;
        }

        // new response
        if (!$nocmt
            && ($prow->has_author($this->user) || $this->allow_admin)
            && $this->conf->any_response_open) {
            foreach ($this->conf->response_round_list() as $rrd) {
                $cr = $this->response_by_id($rrd->id)
                    ?? CommentInfo::make_response_template($rrd, $prow);
                if ($this->user->can_edit_response($prow, $cr)) {
                    if ($cr->commentId) {
                        $what = $cr->commentType & CommentInfo::CT_DRAFT ? "Edit draft" : "Edit";
                    } else {
                        $what = "Add";
                    }
                    $title_prefix = $rrd->unnamed ? "" : "{$rrd->name} ";
                    $img = Ht::img("comment48.svg", "[{$what} response]", $dlimgjs);
                    $uk = $author_view ? ' class="font-weight-bold"' : '';
                    $cid = $cr->unparse_html_id();
                    $t[] = "<a class=\"uic js-edit-comment noul revlink\" href=\"#{$cid}\">{$img} <u{$uk}>{$what} {$title_prefix}response</u></a>";
                    $any_comments = true;
                }
            }
        }

        // override conflict
        if ($this->user->privChair && !$this->allow_admin) {
            $t[] = "<span class=\"revlink\">You can’t override your conflict because this {$this->conf->snouns[0]} has an administrator.</span>";
        }

        $aut = "";
        if ($prow->has_author($this->user)) {
            if ($prow->author_by_email($this->user->email)) {
                $aut = $this->conf->_5("<5>You are an <span class=\"author\">author</span> of this {submission}.");
            } else {
                $aut = $this->conf->_5("<5>You are a <span class=\"author\">contact</span> for this {submission}.");
            }
        } else if ($prow->has_conflict($this->user)) {
            $aut = $this->conf->_5("<5>You have a <span class=\"conflict\">conflict</span> with this {submission}.");
        }
        return $pret
            . ($aut ? "<p class=\"sd\">{$aut}</p>" : "")
            . ($any_comments ? CommentInfo::script($prow, $this->user) : "")
            . (empty($t) ? "" : '<p class="sd">' . join("", $t) . '</p>');
    }

    private function _review_overview_card($rtable, $ifempty, $msgs) {
        $t = "";
        if ($rtable) {
            $t .= $this->review_table();
        }
        $t .= $this->_review_links();
        if (($empty = ($t === ""))) {
            $t = $ifempty;
        }
        if ($msgs) {
            $t .= join("", $msgs);
        }
        if ($t) {
            echo '<div class="pcard notecard">', $t, '</div>';
        }
        return $empty;
    }

    private function include_comments() {
        return !$this->allreviewslink
            && (!empty($this->mycrows)
                || $this->user->new_comment_flags($this->prow) !== 0
                || $this->conf->any_response_open);
    }

    function print_prepare_reviews() {
        if ($this->prow->managerContactId === $this->user->contactXid
            && !$this->user->privChair) {
            $this->_paptabSepContaining("You are this {$this->conf->snouns[0]}’s administrator.");
        }

        // text format link
        $m = $viewable = [];
        foreach ($this->viewable_rrows as $rr) {
            if ($rr->reviewStatus >= ReviewInfo::RS_DRAFTED) {
                $viewable[] = "reviews";
                break;
            }
        }
        foreach ($this->crows as $cr) {
            if ($this->user->can_view_comment($this->prow, $cr)) {
                $viewable[] = "comments";
                break;
            }
        }
        if (!empty($viewable)) {
            $m[] = '<p class="sd mt-5"><a href="' . Ht::escape_attr($this->prow->reviewurl(["m" => "r", "text" => 1])) . '" class="noul">'
                . Ht::img("txt24.svg", "Text", "dlimg")
                . "&nbsp;<u>" . ucfirst(join(" and ", $viewable))
                . " in plain text</u></a></p>";
        }

        $no_reviews = $this->_review_overview_card(true, '<p class="sd">There are no reviews or comments for you to view.</p>', $m);
        $this->need_rc_mode = $no_reviews ? 0 : 1;
    }

    /** @param int $respround
     * @return ?CommentInfo */
    private function response_by_id($respround) {
        foreach ($this->mycrows as $cr) {
            if (($cr->commentType & CommentInfo::CT_RESPONSE) !== 0
                && $cr->commentRound == $respround)
                return $cr;
        }
        return null;
    }

    /** @param list<ReviewInfo> $rrows
     * @param bool $comments */
    function print_rc($rrows, $comments) {
        $rcs = [];
        $any_submitted = false;
        foreach ($rrows as $rrow) {
            if ($rrow->reviewStatus >= ReviewInfo::RS_DRAFTED
                || !empty($rrow->message_list)) {
                $rcs[] = $rrow;
                $any_submitted = $any_submitted || $rrow->reviewStatus >= ReviewInfo::RS_COMPLETED;
            }
        }
        if ($comments && $this->mycrows) {
            $rcs = $this->prow->merge_reviews_and_comments($rcs, $this->mycrows);
        }

        $s = "";
        $ncmt = 0;
        $pex = new PaperExport($this->user);
        $pex->set_ignore_soft_word_limits(true);
        foreach ($rcs as $rc) {
            if (isset($rc->reviewId)) {
                $rcj = $pex->review_json($this->prow, $rc);
                if (($any_submitted || $rc->reviewStatus === ReviewInfo::RS_APPROVED)
                    && $rc->reviewStatus < ReviewInfo::RS_COMPLETED
                    && !$this->user->is_my_review($rc)) {
                    $rcj->collapsed = true;
                }
                $s .= "hotcrp.add_review(" . json_encode_browser($rcj) . ");\n";
            } else {
                ++$ncmt;
                $rcj = $pex->comment_json($this->prow, $rc);
                $s .= "hotcrp.add_comment(" . json_encode_browser($rcj) . ");\n";
            }
        }

        if ($comments) {
            $cs = [];
            if (($crow = CommentInfo::make_new_template($this->user, $this->prow))
                && $crow->commentType !== 0) {
                $cs[] = $crow;
            }
            if ($this->admin || $this->prow->has_author($this->user)) {
                foreach ($this->conf->response_round_list() as $rrd) {
                    if (!$this->response_by_id($rrd->id)
                        && $rrd->relevant($this->user, $this->prow)) {
                        $crow = CommentInfo::make_response_template($rrd, $this->prow);
                        if ($this->user->can_edit_response($this->prow, $crow)) {
                            $cs[] = $crow;
                        }
                    }
                }
            }
            foreach ($cs as $crow) {
                ++$ncmt;
                $s .= "hotcrp.add_comment(" . json_encode_browser($pex->comment_json($this->prow, $crow)) . ");\n";
            }
        }

        if ($ncmt) {
            CommentInfo::print_script($this->prow, $this->user);
        }
        if ($s !== "") {
            echo Ht::unstash_script($s);
        }
    }

    function request_comments() {
        assert($this->need_rc_mode === 0);
        $this->need_rc_mode = 2;
    }

    function print_finish_reviews() {
        if ($this->need_rc_mode === 1) {
            $this->print_rc($this->viewable_rrows, $this->include_comments());
        } else if ($this->need_rc_mode === 2) {
            $this->print_rc([], $this->include_comments());
        } else if ($this->need_rc_mode === 3) {
            $this->print_rc([$this->editrrow], false);
        }
    }

    function print_no_reviews_message() {
        assert($this->edit_mode === 0);

        $m = [];
        if ($this->all_rrows
            && ($whyNot = $this->user->perm_view_review($this->prow, null))) {
            $m[] = "<p class=\"sd\">You can’t see the reviews for this {$this->conf->snouns[0]}. " . $whyNot->unparse_html() . "</p>";
        }
        if (!$this->conf->time_review_open()
            && $this->prow->review_type($this->user)) {
            if ($this->rrow) {
                $m[] = "<p class=\"sd\">You can’t edit your review because the site is not open for reviewing.</p>";
            } else {
                $m[] = "<p class=\"sd\">You can’t begin your assigned review because the site is not open for reviewing.</p>";
            }
        }

        $this->_review_overview_card($this->user->can_view_review_assignment($this->prow, null), "", $m);
    }

    /** @param bool $editable
     * @return bool */
    private function _mark_review_messages($editable, ReviewInfo $rrow) {
        if (($this->user->is_owned_review($this->prow, $rrow) || $this->admin)
            && !$this->conf->time_review($rrow->reviewRound, $rrow->reviewType, true)) {
            if ($this->conf->time_review_open()) {
                $t = '<5>You can’t edit your review because the ' . $this->conf->hotlink("review deadline", "deadlines") . ' has passed.';
            } else {
                $t = "<0>You can’t edit your review because the site is not open for reviewing.";
            }
            if (!$this->admin) {
                $rrow->message_list[] = MessageItem::urgent_note($t);
                return false;
            } else {
                $rrow->message_list[] = MessageItem::warning("{$t} As an administrator, you can override this deadline.");
            }
        } else if (!$this->user->can_edit_review($this->prow, $rrow)) {
            return false;
        }

        // administrator?
        if (!$this->user->is_my_review($rrow)) {
            if ($this->user->is_owned_review($this->prow, $rrow)) {
                $rrow->message_list[] = MessageItem::marked_note("<0>This isn’t your review, but you can make changes since you requested it.");
            } else if ($this->admin) {
                $rrow->message_list[] = MessageItem::marked_note("<0>This isn’t your review, but as an administrator you can still make changes.");
            }
        }

        // delegate?
        if (!$rrow->reviewSubmitted
            && $rrow->contactId == $this->user->contactId
            && $rrow->reviewType == REVIEW_SECONDARY
            && $this->conf->ext_subreviews < 3) {
            $ndelegated = 0;
            $napproval = 0;
            foreach ($this->prow->all_reviews() as $rr) {
                if ($rr->reviewType === REVIEW_EXTERNAL
                    && $rr->requestedBy === $rrow->contactId) {
                    ++$ndelegated;
                    if ($rr->reviewStatus === ReviewInfo::RS_DELIVERED) {
                        ++$napproval;
                    }
                }
            }

            if ($ndelegated == 0) {
                $t = "<5>As a secondary reviewer, you can " . $this->conf->hotlink("delegate this review to an external reviewer", "assign", ["p" => $rrow->paperId]) . ", but if your external reviewer declines to review the paper, you should complete this review yourself.";
            } else if ($rrow->reviewNeedsSubmit == 0) {
                $t = "<0>A delegated external reviewer has submitted their review, but you can still complete your own if you’d like.";
            } else if ($napproval) {
                $t = "<0>A delegated external reviewer has submitted their review for approval. If you approve that review, you won’t need to submit your own.";
            } else {
                $t = "<0>Your delegated external reviewer has not yet submitted a review. If they do not, you should complete this review yourself.";
            }
            $rrow->message_list[] = MessageItem::marked_note($t);
        }

        return $editable;
    }

    function print_review_form() {
        $editable = $this->mode === "re";
        if ($this->editrrow) {
            $editable = $this->_mark_review_messages($editable, $this->editrrow);
        }
        if (!$editable) {
            assert($this->need_rc_mode === 0);
            $this->need_rc_mode = 3;
            return;
        }
        if (!$this->user->can_clickthrough("review", $this->prow)) {
            self::print_review_clickthrough();
        }
        $rvalues = $this->review_values ?? new ReviewValues($this->user);
        $this->conf->review_form()->print_form($this->prow, $this->editrrow, $this->user, $rvalues);
    }

    function print_main_link() {
        // intended for pages like review editing where we need a link back
        $title = count($this->viewable_rrows) > 1 ? "All reviews" : "Main";
        echo '<div class="pcard notecard"><p class="sd">',
            Ht::link(Ht::img("view48.svg", "[{$title}]", ["class" => "dlimg", "width" => 24, "height" => 24]) . "&nbsp;<u>{$title}</u>", $this->prow->hoturl(["m" => $this->paper_page_prefers_edit_mode() ? "main" : null]), ["class" => "noul revlink"]),
            "</p></div>\n";
    }


    function resolve_comments() {
        // should be called before resolve_review to minimize DB transactions for users
        $this->crows = $this->prow->all_comments();
        $this->mycrows = $this->prow->viewable_comments($this->user, true);
        $this->prow->_row_set->prefetch_conflict_users();
    }

    /** @param bool $want_review
     * @suppress PhanAccessReadOnlyProperty */
    function resolve_review($want_review) {
        $this->prow->ensure_full_reviews();
        $this->all_rrows = $this->prow->reviews_as_display();
        $this->viewable_rrows = [];
        $rf = $this->conf->review_form();
        $unneeded_fields = $this->admin ? [] : $rf->all_fields();
        foreach ($this->all_rrows as $rrow) {
            if ($this->user->can_view_review($this->prow, $rrow)) {
                $this->viewable_rrows[] = $rrow;
                if (!empty($unneeded_fields)) {
                    $bound = $this->user->view_score_bound($this->prow, $rrow);
                    $viewable_fields = [];
                    foreach ($unneeded_fields as $f) {
                        if ($f->view_score > $bound
                            && ($fv = $rrow->fields[$f->order]) !== null
                            && ($f->test_exists($rrow)
                                || $this->user->is_my_review($rrow))) {
                            $viewable_fields[] = $f;
                        }
                    }
                    foreach ($viewable_fields as $f) {
                        unset($unneeded_fields[$f->short_id]);
                    }
                }
            }
        }
        $fj = [];
        foreach ($rf->all_fields() as $f) {
            if (!isset($unneeded_fields[$f->short_id])) {
                $fj[] = $f->export_json(ReviewField::UJ_EXPORT);
            }
        }
        Ht::stash_script("hotcrp.set_review_form(" . json_encode_browser($fj) . ")");

        $this->rrow = $this->prow->review_by_ordinal_id((string) $this->qreq->reviewId);

        $myrrow = $approvable_rrow = null;
        foreach ($this->viewable_rrows as $rrow) {
            if ($rrow->contactId === $this->user->contactId
                || (!$myrrow && $this->user->is_my_review($rrow))) {
                $myrrow = $rrow;
            }
            if (($rrow->requestedBy === $this->user->contactId || $this->admin)
                && $rrow->reviewStatus === ReviewInfo::RS_DELIVERED
                && !$approvable_rrow) {
                $approvable_rrow = $rrow;
            }
        }

        if ($this->rrow) {
            $this->editrrow = $this->rrow;
        } else if (!$approvable_rrow
                   || ($myrrow
                       && $myrrow->reviewStatus !== 0
                       && !$this->prefer_approvable)) {
            $this->editrrow = $myrrow;
        } else {
            $this->editrrow = $approvable_rrow;
        }

        if ($want_review
            && ($this->editrrow
                ? $this->user->can_edit_review($this->prow, $this->editrrow)
                : $this->user->can_create_review($this->prow, $this->user))) {
            $this->mode = "re";
        }

        // fix mode
        if ($this->mode === "re"
            && $this->rrow
            && !$this->user->can_edit_review($this->prow, $this->rrow)
            && ($this->rrow->contactId != $this->user->contactId
                || $this->rrow->reviewStatus >= ReviewInfo::RS_COMPLETED)) {
            $this->mode = "p";
        }
        if ($this->mode === "p"
            && $this->rrow
            && !$this->user->can_view_review($this->prow, $this->rrow)) {
            $this->rrow = $this->editrrow = null;
        }
        if ($this->mode === "p"
            && $this->prow->paperId
            && empty($this->viewable_rrows)
            && empty($this->mycrows)
            && !$this->allow_admin
            && $this->qreq->page() === "paper"
            && ($this->allow_admin || $this->allow_edit())
            && ($this->prow->timeSubmitted <= 0
                || $this->prow->submission_round()->time_submit(true))) {
            $this->mode = "edit";
        }
    }

    /** @return list<ReviewInfo> */
    function all_reviews() {
        return $this->all_rrows;
    }
}

class PaperTableFieldRender {
    /** @var PaperOption */
    public $option;
    /** @var int */
    public $view_state;
    /** @var false|string */
    public $title_html;
    /** @var string */
    public $value;
    /** @var ?bool */
    public $value_long;

    /** @param PaperOption $option
     * @param int $view_state */
    function __construct($option, $view_state, FieldRender $fr) {
        $this->option = $option;
        $this->view_state = $view_state;
        // FieldRender::$title is plain text; `false` means the value contains the title
        $this->title_html = $fr->title === false ? false : htmlspecialchars((string) $fr->title);
        $this->value = $fr->value;
        $this->value_long = $fr->value_long;
    }
}
