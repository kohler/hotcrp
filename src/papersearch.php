<?php
// papersearch.php -- HotCRP class for searching for papers
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class SearchScope {
    /** @var ?SearchExpr */
    public $defkw;
    /** @var bool */
    public $defkw_error = false;
    /** @var int */
    public $depth;
    /** @var list<null|SearchExpr|SearchCompilerOperator> */
    public $stack = [];
    /** @var ?SearchCompilerOperator */
    public $opstack;
    /** @var list<SearchTerm> */
    public $out = [];

    /** @param ?SearchExpr $defkw
     * @param int $depth */
    function __construct($defkw, $depth) {
        $this->defkw = $defkw;
        $this->depth = $depth;
    }
}

class SearchCompilerOperator {
    /** @var int */
    public $kwpos1;
    /** @var int */
    public $pos2;
    /** @var ?SearchTerm */
    public $st;
    /** @var int */
    public $pos;
    /** @var ?SearchCompilerOperator */
    public $parent;
    /** @var ?SearchCompilerOperator */
    public $real_parent;

    /** @param SearchExpr $sa
     * @param int $pos
     * @param ?SearchCompilerOperator */
    function __construct($sa, $pos, $parent) {
        $this->kwpos1 = $sa->kwpos1;
        $this->pos2 = $sa->pos2;
        $this->st = SearchTerm::make_op($sa->op);
        $this->pos = $pos;
        $this->parent = $parent;
        if ($parent) {
            $this->real_parent = $parent->st ? $parent : $parent->real_parent;
        }
    }
}

class SearchStringContext {
    /** @var string */
    public $q;
    /** @var int */
    public $ppos1;
    /** @var int */
    public $ppos2;
    /** @var int */
    public $depth;
    /** @var ?int */
    public $cost;
    /** @var ?SearchStringContext */
    public $parent;
    /** @var ?SearchStringContext */
    public $root;

    /** @param ?string $q
     * @param int $ppos1
     * @param int $ppos2
     * @param ?SearchStringContext $parent */
    private function __construct($q, $ppos1, $ppos2, $parent) {
        $this->q = $q;
        $this->ppos1 = $ppos1;
        $this->ppos2 = $ppos2;
        $this->depth = $parent ? $parent->depth + 1 : 1;
        $this->parent = $parent;
        $this->root = $parent ? $parent->root ?? $parent : null;
    }

    /** @param string $q
     * @param ?SearchStringContext $skeleton
     * @return SearchStringContext */
    static function make($q, $skeleton = null) {
        if (!$skeleton) {
            return new SearchStringContext($q, 0, 0, null);
        }
        assert($skeleton->q === null);
        $skeleton->q = $q;
        return $skeleton;
    }

    /** @param int $pos1
     * @param int $pos2
     * @return SearchStringContext */
    function child($pos1, $pos2) {
        return new SearchStringContext(null, $pos1, $pos2, $this);
    }

    /** @param MessageItem $mi
     * @param int $pos1
     * @param int $pos2
     * @return list<MessageItem> */
    function add_context($mi, $pos1, $pos2) {
        $mis = [$mi];
        $ssc = $this;
        $skip = $this->depth > 5 ? $this->depth - 2 : -1;
        while (true) {
            if ($ssc->depth > $skip || $ssc->depth < 3) {
                $mi->pos1 = $pos1;
                $mi->pos2 = $pos2;
                $mi->context = $ssc->q ? : "<empty>";
            }
            if (!$ssc->parent) {
                break;
            }
            $mi->nested_context = true;
            $mi = MessageItem::inform_at($mi->field, "");
            $pos1 = $ssc->ppos1;
            $pos2 = $ssc->ppos2;
            $ssc = $ssc->parent;
            if ($ssc->depth > $skip || $ssc->depth < 3) {
                $mi->landmark = "→ expanded from";
                $mis[] = $mi;
            } else if ($ssc->depth === $skip) {
                $mi->landmark = "→ (…". ($this->depth - 4) . " more expansions…)";
                $mi->pos1 = -1;
                $mi->context = "";
                $mis[] = $mi;
            }
        }
        return $mis;
    }

    /** @return ?int */
    function cost() {
        $ssc = $this->root ?? $this;
        return $ssc->cost;
    }

    /** @param int $cost
     * @return ?int */
    function charge($cost = 1) {
        $ssc = $this->root ?? $this;
        if ($ssc->cost !== null) {
            $ssc->cost += min(PHP_INT_MAX - $ssc->cost, $cost);
        }
        return $ssc->cost;
    }

    function charge_abort() {
        $ssc = $this->root ?? $this;
        $ssc->cost = PHP_INT_MAX;
    }
}

class SearchQueryInfo {
    /** @var PaperSearch
     * @readonly */
    public $srch;
    /** @var array<string,?list<string>> */
    public $tables = [];
    /** @var array<string,string> */
    public $columns = [];
    /** @var array<string,mixed> */
    public $query_options = [];
    /** @var int */
    private $context = 0;
    private $_has_my_review = false;
    private $_has_review_signatures = false;
    /** @var list<ReviewField> */
    private $_review_scores;

    const CTX_REQUIRED = 0;
    const CTX_OPTIONAL = 1;
    const CTX_ANY = 2;

    function __construct(PaperSearch $srch) {
        $this->srch = $srch;
        if (!$srch->user->allow_admin_all()) {
            $this->add_reviewer_columns();
        }
        $this->tables["Paper"] = [];
    }

    /** @return 0|1|2 */
    function context() {
        return $this->context;
    }

    /** @return bool */
    function required() {
        return $this->context === self::CTX_REQUIRED;
    }

    /** @return bool */
    function included() {
        return $this->context <= self::CTX_OPTIONAL;
    }

    /** @param 0|1|2 $context
     * @return 0|1|2 */
    function set_context($context) {
        $old_context = $this->context;
        $this->context = max($this->context, $context);
        return $old_context;
    }

    /** @param string $table
     * @param list<string> $joiner
     * @param bool $required
     * @return ?string */
    function try_add_table($table, $joiner, $required = false) {
        // All added tables must match at most one Paper row each,
        // except MyReviews. A `_`-suffixed name is numbered, but reuses an
        // existing table with the same definition.
        if (str_ends_with($table, "_")) {
            $prefix = $table;
            $table .= count($this->tables);
            foreach ($this->tables as $t => $tj) {
                if (str_starts_with($t, $prefix)
                    && array_slice($tj, 1) === array_slice($joiner, 1)) {
                    $table = $t;
                    break;
                }
            }
        }
        if (!isset($this->tables[$table])) {
            if (!$required && count($this->tables) > 32) {
                return null;
            }
            $this->tables[$table] = $joiner;
        } else if ($joiner[0] === "join") {
            $this->tables[$table][0] = "join";
        }
        return $table;
    }

    /** @param string $table
     * @param list<string> $joiner
     * @return string */
    function add_table($table, $joiner = null) {
        return $this->try_add_table($table, $joiner, true);
    }

    /** @param string $name
     * @return bool */
    function has_column($name) {
        return isset($this->columns[$name]);
    }

    /** @param string $name
     * @param string $expr */
    function add_column($name, $expr) {
        assert(!isset($this->columns[$name]) || $this->columns[$name] === $expr);
        $this->columns[$name] = $expr;
    }

    /** @return ?string */
    function conflict_table(Contact $user) {
        if ($user->contactXid > 0) {
            return $this->add_table("PaperConflict{$user->contactXid}", ["left join", "PaperConflict", "{}.contactId={$user->contactXid}"]);
        }
        return null;
    }
    function add_options_columns() {
        $this->columns["optionIds"] = "coalesce((select group_concat(PaperOption.optionId, '#', value) from PaperOption force index (primary) where paperId=Paper.paperId), '')";
    }
    function add_topics_columns() {
        if ($this->srch->conf->has_topics()) {
            $this->columns["topicIds"] = "coalesce((select group_concat(topicId) from PaperTopic force index (primary) where PaperTopic.paperId=Paper.paperId), '')";
        }
    }
    function add_my_conflictType_column() {
        $ct = $this->conflict_table($this->srch->user);
        $this->add_column("conflictType", $ct ? "{$ct}.conflictType" : "null");
    }
    function add_reviewer_columns() {
        $this->_has_my_review = true;
    }
    function add_review_signature_columns() {
        $this->_has_review_signatures = true;
    }
    function finish_reviewer_columns() {
        $user = $this->srch->user;
        if ($this->_has_my_review) {
            $this->add_my_conflictType_column();
        }
        if ($this->_has_review_signatures) {
            $this->add_column("reviewSignatures", "coalesce((select " . ReviewInfo::review_signature_sql($user->conf, $this->_review_scores) . " from PaperReview r force index (primary) where r.paperId=Paper.paperId), '')");
        } else if ($this->_has_my_review) {
            if (isset($this->tables["MyReviews"])) {
                $this->add_column("myReviewPermissions", "coalesce(" . PaperInfo::my_review_permissions_sql("MyReviews.") . ", '')");
            } else if (($act_reviewer_sql = $user->act_reviewer_sql("PaperReview", false)) === "false") {
                $this->add_column("myReviewPermissions", "''");
            } else {
                $this->add_column("myReviewPermissions", "coalesce((select " . PaperInfo::my_review_permissions_sql() . " from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId and {$act_reviewer_sql} group by paperId), '')");
            }
        }
    }
    /** @param ReviewField $f */
    function add_score_column($f) {
        if (is_string($f)) {
            error_log("add_score_column error: " . debug_string_backtrace());
            $f = $this->srch->conf->review_field($f);
        }
        $this->add_review_signature_columns();
        if ($f && $f->main_storage && !in_array($f, $this->_review_scores ?? [], true)) {
            $this->_review_scores[] = $f;
        }
    }
    function add_review_word_count_columns() {
        $this->add_review_signature_columns();
        if (!isset($this->columns["reviewWordCountSignature"])) {
            $this->add_column("reviewWordCountSignature", "coalesce((select group_concat(coalesce(reviewWordCount,'.') order by reviewId) from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId), '')");
        }
    }
    function add_comment_signature_columns() {
        if (!isset($this->columns["commentSkeletonInfo"])) {
            $this->add_column("commentSkeletonInfo", "coalesce((select group_concat(commentId, ';', contactId, ';', commentType, ';', commentRound, ';', timeModified, ';', coalesce(commentTags,'') separator '|') from PaperComment where paperId=Paper.paperId), '')");
        }
    }
    function add_allConflictType_column() {
        if (!isset($this->columns["allConflictType"])) {
            $this->add_column("allConflictType", "coalesce((select group_concat(contactId, ' ', conflictType) from PaperConflict force index (paperId) where PaperConflict.paperId=Paper.paperId), '')");
        }
    }
    function add_primary_document_columns() {
        // columns consumed by `PaperInfo::viewable_primary_document` and
        // `DocumentInfo::make_primary_document`
        $this->add_column("paperStorageId", "Paper.paperStorageId");
        $this->add_column("finalPaperStorageId", "Paper.finalPaperStorageId");
        $this->add_column("mimetype", "Paper.mimetype");
        $this->add_column("sha1", "Paper.sha1");
        $this->add_column("timestamp", "Paper.timestamp");
        $this->add_column("size", "Paper.size");
        $this->add_column("pdfFormatStatus", "Paper.pdfFormatStatus");
    }
}

class PaperSearch extends MessageSet {
    /** Maximum nesting of default-keyword groups like `ti:(...)` */
    const MAX_KEYWORD_DEPTH = 40;
    /** Maximum cost allowed for a search string */
    const MAX_COST = 20000;

    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $user;
    /** @var string
     * @readonly */
    public $q;
    /** @var string
     * @readonly */
    private $_qt;
    /** @var ?Contact
     * @readonly
     * Null unless the requested reviewer differs from `$user`. */
    private $_reviewer_user;

    /** @var ?SearchTerm */
    private $_qe;
    /** @var Limit_SearchTerm
     * @readonly */
    private $_limit_qe;
    /** @var int */
    private $_limit_override;
    /** @var bool */
    private $_has_qe = false;
    /** @var bool */
    private $_need_pretest = false;

    /** @var int
     * @readonly */
    public $expand_automatic = 0;
    /** @var bool */
    private $_allow_deleted = false;
    /** @var 0|1|2 */
    private $_warn_missing = 0;
    /** @var bool */
    private $_use_viewer_permissions = false;
    /** @var ?string */
    private $_urlbase;
    /** @var ?array<string,string> */
    private $_urlbase_args;
    /** @var ?string
     * @readonly */
    private $_req_sort; // XXX should be used more often maybe
    /** @var ?string
     * @readonly */
    private $_req_scoresort;

    /** @var ?list<ContactSearch> */
    private $_contact_searches;
    /** @var ?SearchStringContext */
    private $_string_context;
    /** @var list<int> */
    private $_matches;
    /** @var list<int> */
    private $_sorted_matches;
    /** @var ?Then_SearchTerm */
    private $_then_term;
    /** @var ?array<int,int> */
    private $_then_map;
    /** @var ?array<int,list<string>> */
    private $_highlight_map;
    /** @var ?list<SearchTerm> */
    private $_group_slice_terms;
    /** @var ?WeakMap<SearchTerm,Highlight_SearchVisitor> */
    private $_highlighters;

    static private $search_type_descriptions = [
        "a" => "Your {submissions}",
        "accepted" => "Accepted",
        "active" => "Active",
        "admin" => "{Submissions} you administer",
        "all" => "All",
        "alladmin" => "{Submissions} you’re allowed to administer",
        "ar" => "Your {submissions} and reviews",
        "lead" => "Your discussion leads",
        "none" => "None",
        "r" => "Your reviews",
        "req" => "Your review requests",
        "reviewable" => "Reviewable",
        "rout" => "Your incomplete reviews",
        "s" => "Submitted",
        "sa" => "All submitted",
        "undecided" => "Undecided",
        "unsub" => "Draft {submissions}",
        "viewable" => "{Submissions} you can view"
    ];

    /** @param Qrequest $qreq
     * @return array<string,mixed> */
    static function qreq_subset($qreq) {
        return $qreq->subset_as_array("q", "t", "qt", "reviewer", "sort", "scoresort");
    }

    // NB: `$options` can come from an unsanitized user request.
    /** @param string|array|Qrequest $options */
    function __construct(Contact $user, $options) {
        if (is_string($options)) {
            $options = ["q" => $options];
        }

        // contact facts
        $this->conf = $user->conf;
        $this->user = $user;
        if ($this->conf->is_updating_automatic_tags()) {
            $this->expand_automatic = 1;
        }
        $this->set_message_formatter($this->conf);

        // query fields
        // NB: If a complex query field, e.g., "re", "tag", or "option", is
        // default, then it must be the only default or query construction
        // will break.
        $this->_qt = self::_canonical_qt($options["qt"] ?? null);

        // the query itself
        $q = trim($options["q"] ?? "");
        if (!is_valid_utf8($q)) {
            $q = UnicodeHelper::utf8_replace_invalid($q);
            is_valid_utf8($q); // mark valid, so later /u matches skip checks
        }
        $this->q = $q;
        $this->_string_context = SearchStringContext::make($this->q);
        $this->_string_context->cost = 0;
        $this->_req_sort = $options["sort"] ?? null;
        $this->_req_scoresort = $options["scoresort"] ?? null;

        // reviewer
        if (($reviewer = $options["reviewer"] ?? null)) {
            $ruser = null;
            if (is_string($reviewer)) {
                if (strcasecmp($reviewer, $user->email) === 0) {
                    $ruser = $user;
                } else if (($roles = $user->viewable_roles_mask()) !== 0
                           && ($u = $this->conf->pc_member_by_email($reviewer))
                           && ($u->roles & $roles) !== 0) {
                    $ruser = $u;
                }
            } else if (is_object($reviewer) && ($reviewer instanceof Contact)) {
                $ruser = $reviewer;
            }
            if ($ruser && $ruser->contactXid !== $this->user->contactXid) {
                assert($ruser->contactId > 0);
                $this->_reviewer_user = $ruser;
            }
        }

        // paper selection
        $tsoft = friendly_boolean($options["tsoft"] ?? null);
        if (isset($options["t"])
            && $options["t"] !== ""
            && $options["t"] !== "default") {
            $lnames = Limit_SearchTerm::canonical_names($this->conf, $options["t"]);
            $limit = $lnames[0] ?? "none";
            $tsoft = $tsoft ?? false;
        } else {
            $limit = "default";
            $tsoft = $tsoft ?? true;
        }
        $lword = SearchWord::make_simple($limit);
        $this->_limit_qe = Limit_SearchTerm::parse($limit, $lword, $this);
        $this->_limit_qe->set_base();
        $this->_limit_override = $tsoft ? 0 : -1;
    }

    private function clear_compilation() {
        $this->clear_messages();
        $this->_qe = null;
        // XXX does not reset _limit_override, that should be ok
        $this->_then_term = null;
        $this->_contact_searches = null;
        $this->_matches = null;
        $this->_sorted_matches = null;
    }

    /** @param bool $x
     * @return $this */
    function set_allow_deleted($x) {
        assert($this->_qe === null);
        $this->_allow_deleted = $x;
        return $this;
    }

    /** @param string $base
     * @param array $args
     * @return $this */
    function set_urlbase($base, $args = []) {
        assert($this->_urlbase === null);
        $this->_urlbase = $base;
        $this->_urlbase_args = $args;
        return $this;
    }

    /** @param bool|int $x
     * @return $this
     * @suppress PhanAccessReadOnlyProperty */
    function set_expand_automatic($x) {
        $n = (int) $x;
        if ($this->_qe !== null
            && ($this->expand_automatic > 0) !== ($n > 0)) {
            $this->clear_compilation();
        }
        $this->expand_automatic = $n;
        return $this;
    }

    /** @param bool|0|1|2 $x
     * @return $this */
    function set_warn_missing($x) {
        $this->_warn_missing = (int) $x;
        return $this;
    }

    /** @param bool $x
     * @return $this */
    function set_use_viewer_permissions($x) {
        $this->_use_viewer_permissions = $x;
        return $this;
    }

    /** @return Limit_SearchTerm */
    function limit_term() {
        return $this->_limit_qe;
    }
    /** @return string */
    function limit() {
        return $this->_limit_qe->limit;
    }
    /** @return bool */
    function show_submitted_status() {
        return in_array($this->limit(), ["a", "active", "all"], true)
            && !$this->query_is_re_me();
    }
    /** @return bool */
    function limit_explicit() {
        if ($this->_limit_override === 0 && !$this->_has_qe) {
            $this->main_term();
        }
        return $this->_limit_override > 0;
    }

    /** @return Contact */
    function reviewer_user() {
        return $this->_reviewer_user ?? $this->user;
    }
    /** @return bool */
    function query_is_re_me() {
        return $this->q === "re:me" && $this->_reviewer_user === null;
    }
    /** @return bool */
    function use_viewer_permissions() {
        return $this->_use_viewer_permissions;
    }


    /** @return MessageSet */
    function message_set() {
        return $this;
    }

    /** @return bool */
    function has_problem() {
        $this->_has_qe || $this->main_term();
        return parent::has_problem();
    }

    /** @return list<MessageItem> */
    function message_list() {
        $this->_has_qe || $this->main_term();
        return parent::message_list();
    }

    /** @param string $message
     * @return MessageItem */
    function warning($message) {
        return $this->warning_at(null, $message);
    }

    /** @param string|MessageItem $message
     * @param int $pos1
     * @param int $pos2
     * @param ?SearchStringContext $context
     * @return list<MessageItem> */
    function expand_message_context($message, $pos1, $pos2, $context) {
        $context = $context ?? $this->_string_context;
        if (is_string($message)) {
            $mi = MessageItem::warning($message);
        } else {
            $mi = $message;
        }
        return $context->add_context($mi, $pos1, $pos2);
    }

    /** @param SearchWord|SearchTerm $sw
     * @param string $message
     * @return MessageItem */
    function lwarning($sw, $message) {
        $mis = $this->expand_message_context($message, $sw->pos1, $sw->pos2, $sw->string_context);
        $this->append_list($mis);
        return $mis[0];
    }


    // PARSING
    // Transforms a search string into an expression object, possibly
    // including "and", "or", and "not" expressions (which point at other
    // expressions).

    /** @param int $ustype
     * @return ContactSearch */
    private function _find_contact_search($ustype, $word) {
        foreach ($this->_contact_searches ?? [] as $cs) {
            if ($cs->type === $ustype && $cs->text === $word)
                return $cs;
        }
        $this->_contact_searches[] = $cs = new ContactSearch($ustype, $word, $this->user);
        $this->_string_context->charge(5);
        return $cs;
    }
    /** @param int $ustype
     * @param SearchWord $sword
     * @return ContactSearch */
    function user_search($ustype, $sword) {
        if ($sword->quoted) {
            $ustype |= ContactSearch::F_QUOTED;
        } else if ($this->user->can_view_user_tags()) {
            $ustype |= ContactSearch::F_TAG;
        }
        $cs = $this->_find_contact_search($ustype, $sword->word);
        foreach ($cs->message_list() as $mi) {
            $this->lwarning($sword, $mi->message);
        }
        return $cs;
    }
    /** @param string $word
     * @param ?bool $quoted
     * @param bool $pc_only
     * @return list<int>
     * @deprecated */
    function matching_uids($word, $quoted, $pc_only) {
        $sw = new SearchWord;
        $sw->qword = $sw->word = $word;
        $sw->quoted = $quoted;
        return $this->user_search(ContactSearch::F_USER | ($pc_only ? ContactSearch::F_PC : 0), $sw)
            ->user_ids();
    }

    /** @var ?AbbreviationMatcher<string> */
    static private $status_matcher;

    static function status_field_matcher(Conf $conf, $word, $quoted = null) {
        if (!self::$status_matcher) {
            self::$status_matcher = new AbbreviationMatcher;
            foreach (["withdrawn" => "w", "submitted" => "s", "ready" => "s", "complete" => "s", "in progress" => "u", "unsubmitted" => "u", "not ready" => "u", "incomplete" => "u", "draft" => "u", "active" => "a", "no submission" => "x"] as $name => $k) {
                self::$status_matcher->add_phrase($name, $k);
            }
        }
        if (strlen($word) >= 3
            && ($k = self::$status_matcher->find_all($word))) {
            if (count($k) === 1) {
                if ($k[0] === "w") {
                    return ["timeWithdrawn", ">0"];
                } else if ($k[0] === "s") {
                    return ["timeSubmitted", ">0"];
                } else if ($k[0] === "u") {
                    return ["timeSubmitted", "<=0", "timeWithdrawn", "<=0"];
                } else if ($k[0] === "x") {
                    return ["timeSubmitted", "<=0", "timeWithdrawn", "<=0", "paperStorageId", "<=1"];
                } else {
                    return ["timeWithdrawn", "<=0"];
                }
            }
        }
        return ["outcome", $conf->decision_set()->matchexpr($word)];
    }

    /** @return SearchTerm */
    static function parse_has($word, SearchWord $sword, PaperSearch $srch) {
        $kword = $word;
        $kwdef = $srch->conf->search_keyword($kword, $srch->user);
        if ($kwdef) {
            if ($kwdef->parse_has_function ?? null) {
                $qe = call_user_func($kwdef->parse_has_function, $word, $sword, $srch);
            } else if ($kwdef->has ?? null) {
                $sword2 = SearchWord::make_kwarg($kwdef->has, $sword->kwpos1, $sword->pos1, $sword->pos2, $sword->string_context);
                $sword2->kwexplicit = true;
                $sword2->kwdef = $kwdef;
                $qe = call_user_func($kwdef->parse_function, $kwdef->has, $sword2, $srch);
            } else {
                $qe = null;
            }
            if ($qe) {
                return $qe;
            }
        }
        $srch->lwarning($sword, "<0>Unknown search ‘has:{$word}’");
        return new False_SearchTerm;
    }

    /** @param string $body
     * @param SearchWord $sword
     * @return ?SearchTerm */
    function parse_named_search_body($body, $sword) {
        $context = SearchStringContext::make($body, $this->_string_context->child($sword->kwpos1, $sword->pos2));
        $context->charge();
        $this->_string_context = $context;
        $qe = $this->_search_expression($body);
        $this->_string_context = $context->parent;
        return $qe;
    }

    /** @param string $kw
     * @param ?SearchWord $sword
     * @param ?SearchScope $scope
     * @param bool $is_defkw
     * @return ?object */
    private function _find_search_keyword($kw, $sword, $scope, $is_defkw) {
        $kwdef = $this->conf->search_keyword($kw, $this->user);
        if ($kwdef && ($kwdef->parse_function ?? null)) {
            return $kwdef;
        }
        if ($scope && (!$is_defkw || !$scope->defkw_error)) {
            $xsword = SearchWord::make_kwarg($kw, $sword->kwpos1, $sword->kwpos1, $sword->pos1, $sword->string_context);
            $this->lwarning($xsword, "<0>Unknown search keyword ‘{$kw}:’");
            if ($is_defkw) {
                $scope->defkw_error = true;
            }
        }
        return null;
    }

    /** @param object $kwdef
     * @param SearchWord $sword
     * @param bool $kwexplicit
     * @return SearchTerm */
    private function _kwdef_parse($kwdef, $sword, $kwexplicit) {
        $sword->kwexplicit = $kwexplicit;
        $sword->kwdef = $kwdef;
        $qx = call_user_func($kwdef->parse_function, $sword->word, $sword, $this);
        if ($qx && !is_array($qx)) {
            return $qx;
        } else if ($qx) {
            return SearchTerm::combine_in("or", $this->_string_context, ...$qx);
        }
        return new False_SearchTerm; // assume error already given
    }

    /** @param string $str
     * @return bool */
    static private function _search_word_is_paperid($str) {
        $ch = substr($str, 0, 1);
        return ($ch === "#" || ctype_digit($ch))
            && preg_match('/\A(?:\#?\d++(?:(?:-|–|—)(?:|\#?\d++))?(?:\s*,\s*|\z))+\z/s', $str);
    }

    /** @param string $str
     * @return ?list<string> */
    static private function _search_word_inferred_keyword($str) {
        if (preg_match('/\A([_a-zA-Z0-9][-_.a-zA-Z0-9]*)([=!<>]=?|≠|≤|≥)([^:\"]+\z|[^:\"]*\".*)/s', $str, $m)) {
            return $m;
        }
        return null;
    }

    /** @return list<string> */
    private function _qt_fields() {
        if ($this->_qt === "n") {
            return $this->user->can_view_some_authors() ? ["ti", "ab", "au"] : ["ti", "ab"];
        }
        return [$this->_qt];
    }

    /** @param string $kw
     * @param SearchWord $sword
     * @param SearchScope $scope
     * @return ?SearchTerm */
    private function _search_word($kw, $sword, $scope) {
        // Explicitly provided keyword
        if ($kw !== "") {
            if (($kwdef = $this->_find_search_keyword($kw, $sword, $scope, false))) {
                return $this->_kwdef_parse($kwdef, $sword, true);
            }
            return new False_SearchTerm;
        }

        // Paper ID search term (`1-2`, `#1-#2`, `1-`, etc.)
        if (!$sword->quoted
            && !$scope->defkw
            && self::_search_word_is_paperid($sword->word)) {
            return PaperID_SearchTerm::parse_normal($sword->word);
        }

        // Tag search term
        if (!$sword->quoted
            && !$scope->defkw
            && str_starts_with($sword->word, "#")
            && ($kwdef = $this->_find_search_keyword("hashtag", $sword, null, false))) {
            return $this->_kwdef_parse($kwdef, $sword, false);
        }

        // Inferred keyword: user wrote `ovemer>2`, meant `ovemer:>2`
        if (!$sword->quoted
            && ($m = self::_search_word_inferred_keyword($sword->qword))
            && ($kwdef = $this->_find_search_keyword($m[1], $sword, null, false))) {
            $pos1 = $sword->pos1 + strlen($m[1]);
            if (($m[2] === "=" || $m[2] === "==") && !($kwdef->needs_relation ?? false)) {
                $sw = $m[3];
                $pos1 += strlen($m[2]);
            } else {
                $sw = $m[2] . $m[3];
            }
            $swordi = SearchWord::make_kwarg($sw, $sword->pos1, $pos1, $sword->pos2, $this->_string_context);
            return $this->_kwdef_parse($kwdef, $swordi, true);
        }

        // Default keyword (`ti:(xxx OR yyy)`, etc.)
        if ($scope->defkw) {
            $sword->kwpos1 = $scope->defkw->kwpos1;
            if (($kwdef = $this->_find_search_keyword($scope->defkw->kword, $sword, $scope, true))) {
                return $this->_kwdef_parse($kwdef, $sword, true);
            }
            return new False_SearchTerm;
        }

        // Special words: unquoted `*`, `ANY`, `ALL`, `NONE`; empty string
        if (strlen($sword->qword) <= 4) {
            $qword = strtoupper($sword->qword);
            if ($qword === "NONE") {
                return new False_SearchTerm;
            }
            if ($qword === ""
                || $qword === "*"
                || $qword === "ANY"
                || $qword === "ALL") {
                return new True_SearchTerm;
            }
        }

        // Last case: check preconfigured keywords
        $qt = [];
        foreach ($this->_qt_fields() as $kw) {
            if (($kwdef = $this->_find_search_keyword($kw, $sword, null, false)))
                $qt[] = $this->_kwdef_parse($kwdef, $sword, false);
        }
        return SearchTerm::combine_in("or", $this->_string_context, ...$qt);
    }

    /** @param string $str
     * @return string */
    static function escape_word($str) {
        $pos = SearchParser::span_balanced_parens($str, 0, null, true);
        if ($pos === strlen($str)) {
            return $str;
        }
        return "\"" . str_replace("\"", "\\\"", $str) . "\"";
    }

    /** @param ?SearchExpr $sa
     * @param string $str
     * @param SearchScope $scope
     * @return ?SearchTerm
     *
     * Compiles `$sa` into SearchTerms. Written iteratively rather than
     * recursively so that we don’t construct temporary SearchTerms that are
     * later consumed (e.g., in a string of ANDs or spaces). Destructively
     * consumes its `$sa` argument. */
    private function _compile_expression($sa, $str, $scope) {
        if (!$sa) {
            return null;
        }
        if ($scope->depth >= self::MAX_KEYWORD_DEPTH) {
            $this->_string_context->charge_abort();
            return null;
        }
        $scope->stack[] = $sa;
        while (!empty($scope->stack)) {
            if ($this->_string_context->cost() > self::MAX_COST) {
                return null;
            }
            $sa = array_pop($scope->stack);
            if ($sa === null) {
                $scope->out[] = null;
                continue;
            } else if ($sa instanceof SearchCompilerOperator) {
                assert($scope->opstack === $sa);
                $scope->opstack = $sa->parent;
                // all children of this operator compiled: they occupy
                // $scope->out[$sa->pos:]. Check whether the enclosing
                // operator can adopt them, or finish this operator.
                if ($sa->st
                    && $sa->real_parent
                    && $sa->real_parent->st->op_try_adopt($sa->st, $scope->out, $sa->real_parent->pos, $sa->pos)) {
                    continue;
                }
                if (!$sa->st && count($scope->out) - $sa->pos !== 1) {
                    // parentheses whose children were adopted by the
                    // enclosing operator: nothing to do
                    continue;
                }
                // NB do not array_splice, which introduces O(|out|) work
                if (count($scope->out) - $sa->pos === 1
                    && (!$sa->st || $sa->st->type !== "not")) {
                    $st = $scope->out[$sa->pos];
                } else {
                    for ($i = $sa->pos; $i < count($scope->out); ++$i) {
                        $sa->st->op_append($scope->out[$i], $this->_string_context);
                    }
                    $st = $sa->st->op_finish();
                }
                while ($sa->pos < count($scope->out)) {
                    array_pop($scope->out);
                }
            } else if ($sa->op) {
                // push the operator, then its children in reverse order
                $scope->opstack = new SearchCompilerOperator($sa, count($scope->out), $scope->opstack);
                $scope->stack[] = $scope->opstack;
                for ($i = count($sa->child) - 1; $i >= 0; --$i) {
                    $scope->stack[] = $sa->child[$i];
                }
                $sa->child = null;  // enable GC of the SearchExpr children
                continue;
            } else if ($sa->kword === null && $sa->text === "") {
                $st = new True_SearchTerm;
            } else if ($sa->child !== null
                       && ($kwdef = $this->conf->search_keyword($sa->kword, $this->user))
                       && !($kwdef->allow_parens ?? false)) {
                // Search like `ti:(foo OR bar)` adds a default keyword
                $this->_warn_keyword_group_tail($sa, $str);
                $st = $this->_compile_expression($sa->child[0], $str, new SearchScope($sa, $scope->depth + 1));
            } else {
                if ($sa->child !== null) {
                    $this->_warn_keyword_group_tail($sa, $str);
                }
                $sword = SearchWord::make_kwarg($sa->text, $sa->kwpos1, $sa->pos1, $sa->pos2, $this->_string_context);
                $this->_string_context->charge();
                $st = $this->_search_word($sa->kword ?? "", $sword, $scope);
            }
            if ($st) {
                $st->apply_strspan($sa->kwpos1, $sa->pos2, $this->_string_context);
            }
            $scope->out[] = $st;
        }

        assert(count($scope->out) === 1 && empty($scope->opstack));
        return $scope->out[0];
    }

    /** @param SearchExpr $sa
     * @param string $str */
    private function _warn_keyword_group_tail($sa, $str) {
        // `kw:(...)` ends at its close paren; warn if text follows directly,
        // as in `f:(a)+2`
        $pos2 = $sa->pos2;
        $len = strlen($str);
        if ($pos2 < $len
            && SearchParser::space_len($str, $pos2, $len) === 0
            && !in_array($str[$pos2], [")", "]", "}"], true)) {
            $pos3 = SearchParser::span_balanced_parens($str, $pos2, null, true);
            $tail = substr($str, $pos2, $pos3 - $pos2);
            $sw = SearchWord::make_kwarg($tail, $pos2, $pos2, $pos3, $this->_string_context);
            $this->lwarning($sw, "<0>Expected space after parentheses");
        }
    }

    /** @param string $str
     * @return ?SearchTerm */
    private function _search_expression($str) {
        $splitter = new SearchParser($str, 0, strlen($str));
        $sa = $splitter->parse_expression();
        if ($splitter->overflow) {
            $this->_string_context->charge_abort();
            return null;
        }
        return $this->_compile_expression($sa, $str, new SearchScope(null, 0));
    }


    static private function _canonical_qt($qt) {
        if (in_array($qt, ["ti", "ab", "au", "ac", "co", "re", "tag"], true)) {
            return $qt;
        }
        return "n";
    }

    /** @param ?SearchExpr $sa
     * @param string $type
     * @param string $qt
     * @param Conf $conf
     * @param int $depth
     * @return string */
    static private function _canonicalize_atom($sa, $type, $qt, $conf, $depth) {
        if (!$sa || $depth >= self::MAX_KEYWORD_DEPTH) {
            return "";
        }
        if ($sa->op) {
            $child = [];
            foreach ($sa->flattened_children() as $sac) {
                $child[] = self::_canonicalize_atom($sac, $type, $qt, $conf, $depth);
            }
            if ($sa->op->type === "+" || $sa->op->type === "(") {
                return $child[0];
            } else if ($sa->op->type === "not") {
                if ($child[0] === "") {
                    return "NOT";
                } else if (str_starts_with($child[0], "(")
                           || strpos($child[0], " ") !== false) {
                    return "NOT {$child[0]}";
                }
                return "-{$child[0]}";
            }
            if ($sa->op->type === "space") {
                $op = "";
            } else {
                $op = strtoupper($sa->op->type);
                if ($sa->op->subtype !== null) {
                    $op .= ":{$sa->op->subtype}";
                }
            }
            $a = [];
            foreach ($child as $i => $s) {
                if ($i !== 0 && $op !== "") {
                    $a[] = $op;
                }
                if ($s !== "") {
                    $a[] = $s;
                }
            }
            return "(" . join(" ", $a) . ")";
        }
        if ($sa->kword === null && $sa->text === "") {
            return "";
        }
        if ($sa->child !== null
            && ($kwdef = $conf->search_keyword($sa->kword))
            && !($kwdef->allow_parens ?? false)) {
            // Search like `ti:(foo OR bar)` adds a default keyword; recanonicalize
            $s = self::_canonicalize_atom($sa->child[0], $type, "n", $conf, $depth + 1);
            if (!str_starts_with($s, "(")) {
                $s = "({$s})";
            }
        } else {
            $s = $sa->text;
        }
        if ($sa->kword !== null) {
            return "{$sa->kword}:{$s}";
        } else if ($qt === "n") {
            return $s;
        } else if ($qt === "tag") {
            return "#{$s}";
        }
        return "{$qt}:{$s}";
    }

    static private function _canonical_expression($str, $type, $qt, Conf $conf) {
        $splitter = new SearchParser($str);
        $sa = $splitter->parse_expression(null, $type === "all" ? "SPACE" : "SPACEOR");
        if ($type === "none" && $sa) {
            $sa = SearchExpr::combine("not", $sa);
        }
        return self::_canonicalize_atom($sa, $type, $qt, $conf, 0);
    }

    /** @param ?string $qa
     * @param ?string $qo
     * @param ?string $qx
     * @param ?string $qt
     * @param ?string $t
     * @return string */
    static function canonical_query($qa, $qo, $qx, $qt, Conf $conf, $t = null) {
        $qt = self::_canonical_qt($qt);
        $x = [];
        if ($t !== ""
            && $t !== null
            && ($tn = Limit_SearchTerm::canonical_names($conf, $t)) !== null) {
            $qa = ($qa ?? "") !== "" ? "({$qa}) in:{$tn[1]}" : "in:{$tn[1]}";
        }
        if (($qa = self::_canonical_expression($qa, "all", $qt, $conf)) !== "") {
            $x[] = $qa;
        }
        if (($qo = self::_canonical_expression($qo, "any", $qt, $conf)) !== "") {
            $x[] = $qo;
        }
        if (($qx = self::_canonical_expression($qx, "none", $qt, $conf)) !== "") {
            $x[] = $qx;
        }
        if (count($x) === 1) {
            return preg_replace('/\A\((.*)\)\z/', '$1', $x[0]);
        }
        return join(" AND ", $x);
    }


    // CLEANING
    // Clean an input expression series into clauses.  The basic purpose of
    // this step is to combine all paper numbers into a single group, and to
    // assign review adjustments (rates & rounds).


    // QUERY CONSTRUCTION
    // Build a database query corresponding to an expression.
    // The query may be liberal (returning more papers than actually match);
    // QUERY EVALUATION makes it precise.

    /** Add papers listed by number, whether or not they exist: at most
     * 1000 papers per term, from at most `$nterms` terms.
     * @param SearchTerm $qe
     * @param int &$nterms */
    private function _add_deleted_papers($qe, &$nterms) {
        if (($qe->type !== "or" && $qe->type !== "then" && $qe->type !== "pn")
            || --$nterms < 0) {
            return;
        }
        if ($qe->type === "pn") {
            assert($qe instanceof PaperID_SearchTerm);
            foreach ($qe->id_set()->ids(1000) ?? [] as $p) {
                if (!isset($this->_then_map[$p])) {
                    $this->_matches[] = $p;
                    $this->_then_map[$p] = 0;
                }
            }
            return;
        }
        assert($qe instanceof Op_SearchTerm);
        foreach ($qe->child as $subt) {
            $this->_add_deleted_papers($subt, $nterms);
        }
    }

    /** @param SearchTerm $qe */
    private function _check_missing_papers($qe) {
        $ps = [];
        if ($qe->type === "or" || $qe->type === "then") {
            assert($qe instanceof Op_SearchTerm);
            foreach ($qe->child as $subt) {
                $ps = array_merge($ps, $this->_check_missing_papers($subt));
            }
        } else if ($qe->type === "pn") {
            assert($qe instanceof PaperID_SearchTerm);
            foreach ($qe->id_set()->ranges() as $r) {
                for ($p = $r->first; $p < $r->last && $r->explicit; ++$p) {
                    if (!isset($this->_then_map[$p])) {
                        $ps[] = $p;
                    }
                }
            }
        }
        return $ps;
    }

    /** @param list<int> $pids */
    private function _warn_missing_papers($pids) {
        sort($pids);
        $missingset = $this->user->paper_set(["paperId" => $pids]);
        foreach ($pids as $pid) {
            $prow = $missingset->get($pid);
            $fr = $prow ? $this->user->perm_view_paper($prow) : $this->user->no_paper_whynot($pid);
            if ($fr) {
                $fr->append_to($this, null, 1);
                continue;
            }
            $m = null;
            $args = [$pid];
            if ($this->_warn_missing > 1) {
                $sm = "<5><a href=\"{url}\">{Submission} #{}</a>";
                $args[] = new FmtArg("url", $this->conf->hoturl("paper", ["p" => $pid]));
            } else {
                $sm = "<0>{Submission} #{}";
            }
            if ($this->_limit_qe->is_submitted()) {
                if ($prow->timeWithdrawn > 0) {
                    $m = "{$sm} has been withdrawn";
                } else if ($prow->timeSubmitted <= 0) {
                    $m = "{$sm} is a draft";
                }
            }
            if ($m === null
                && $this->_limit_qe->is_accepted()
                && (!$this->user->can_view_decision($prow) || $prow->outcome_sign <= 0)) {
                $m = "{$sm} is not accepted";
            }
            $m = $m ?? "{$sm} does not match this search";
            $this->warning_at("warn_missing_repeatable", $this->conf->_($m, ...$args));
        }
    }


    // BASIC QUERY FUNCTION

    /** @return SearchTerm */
    function main_term() {
        if ($this->_qe === null) {
            $this->_has_qe = true;
            if ($this->query_is_re_me()
                && !$this->user->is_manager() /* managers can see ghost reviews */) {
                $this->_qe = new Limit_SearchTerm($this, "r");
                $this->_qe->set_implicit();
            } else {
                $qe = $this->_search_expression($this->q);
                if ($this->_string_context->cost() > self::MAX_COST) {
                    $this->error_at("complexity", "<0>Search too complex to evaluate, giving up");
                    $this->_qe = new False_SearchTerm;
                } else {
                    $this->_qe = $qe ?? new True_SearchTerm;
                }
            }

            // check for limit
            if ($this->_limit_override === 0
                && ($xlimit = $this->_qe->get_float("xlimit"))
                && $xlimit->prefer_to($this->_limit_qe)) {
                $this->_limit_override = 1;
                $this->_limit_qe->set_limit($xlimit->named_limit);
            }

            // extract group information
            $this->_then_term = $this->_qe->get_float("ge");
            $this->_group_slice_terms = null;
        }
        return $this->_qe;
    }

    /** @return SearchTerm */
    function full_term() {
        assert($this->user->is_root_user());
        assert(!$this->_has_qe || $this->_qe);
        // returns SearchTerm that includes effect of the limit
        $this->_has_qe || $this->main_term();
        if ($this->limit() === "all") {
            return $this->_qe;
        }
        return SearchTerm::combine("and", $this->_limit_qe, $this->_qe);
    }

    private function _log_sensitive_search() {
        $line = CsvGenerator::quote_join([
            Conf::$now,
            $this->conf->dbname,
            $this->user->contactId,
            $this->user->email,
            $this->limit(),
            $this->q
        ]);
        $fn = $this->conf->opt("sensitiveSearchLog");
        $fn = SiteLoader::resolve($fn === true ? "var/sensitivesearches.csv" : $fn);
        @file_put_contents($fn, "{$line}\n", FILE_APPEND);
    }

    /** @return PaperInfoSet */
    private function _prepare_rowset(SearchTerm $qe) {
        $sqi = new SearchQueryInfo($this);
        $sqi->add_column("paperId", "Paper.paperId");
        // always include columns needed by rights machinery
        $sqi->add_column("timeSubmitted", "Paper.timeSubmitted");
        $sqi->add_column("timeWithdrawn", "Paper.timeWithdrawn");
        $sqi->add_column("outcome", "Paper.outcome");
        $sqi->add_column("leadContactId", "Paper.leadContactId");
        $sqi->add_column("managerContactId", "Paper.managerContactId");
        if ($this->conf->submission_blindness() === Conf::BLIND_OPTIONAL) {
            $sqi->add_column("blind", "Paper.blind");
        }

        // Timing-channel mitigation: an imprecise search returns a SQL
        // superset whose size can depend on information the user cannot see,
        // leaking that information through query time. Once a user has issued
        // too many imprecise searches, fall back to filtering only in PHP.
        // Chairs are exempt, even when acting as others; they can view the
        // hidden data, so their searches leak nothing.
        $sqlexpr = $qe->sqlexpr($sqi);
        if ($sqlexpr !== "true" && !$this->user->base_user()->privChair) {
            $precise_sqlexpr = $qe->precise_sqlexpr($sqi);
        } else {
            $precise_sqlexpr = $sqlexpr;
        }
        $allow_imprecise = $sqlexpr === $precise_sqlexpr
            || $this->user->contact_counter()->sensitive_search_account();
        if (!$allow_imprecise
            && $this->conf->opt("sensitiveSearchLog")) {
            $this->_log_sensitive_search();
        }
        if ($allow_imprecise
            || $this->conf->opt("sensitiveSearchAccountOnly")) {
            $filter = SearchTerm::andjoin_sqlexpr([
                $this->_limit_qe->sqlexpr($sqi), $sqlexpr
            ]);
            $this->_need_pretest = $sqlexpr !== $precise_sqlexpr
                && $qe->need_pretest();
        } else {
            $filter = SearchTerm::andjoin_sqlexpr([
                $this->_limit_qe->sqlexpr($sqi), $precise_sqlexpr
            ]);
            $this->_need_pretest = false;
        }
        //Conf::msg_debugt($filter);
        if ($filter === "false") {
            return new PaperInfoSet($this->conf);
        }

        // add permissions tables and columns
        // XXX some of this should be shared with paperQuery
        if ($this->conf->rights_need_tags()
            || $this->conf->has_tracks() /* XXX probably only need check_track_view_sensitivity */
            || ($sqi->query_options["tags"] ?? false)) {
            $sqi->add_column("paperTags", "coalesce((select group_concat(' ', tag, '#', tagIndex separator '') from PaperTag force index (primary) where PaperTag.paperId=Paper.paperId), '')");
        }
        if ($sqi->query_options["reviewSignatures"] ?? false) {
            $sqi->add_review_signature_columns();
        }
        foreach ($sqi->query_options["scores"] ?? [] as $f) {
            $sqi->add_score_column($f);
        }
        if ($sqi->query_options["reviewWordCounts"] ?? false) {
            $sqi->add_review_word_count_columns();
        }
        if ($sqi->query_options["authorInformation"] ?? false) {
            $sqi->add_column("authorInformation", "Paper.authorInformation");
        }
        if ($sqi->query_options["primaryDocument"] ?? false) {
            $sqi->add_primary_document_columns();
        }
        foreach ($this->conf->rights_terms() as $st) {
            $ctx = $sqi->set_context(SearchQueryInfo::CTX_ANY);
            $st->sqlexpr($sqi);
            $sqi->set_context($ctx);
        }

        // create query
        $sqi->finish_reviewer_columns();
        $q = "select ";
        foreach ($sqi->columns as $colname => $value) {
            $q .= $value . " " . $colname . ", ";
        }
        $q = substr($q, 0, strlen($q) - 2) . "\n    from ";
        foreach ($sqi->tables as $tabname => $value) {
            if (!$value) {
                $q .= $tabname;
            } else {
                $joiners = ["{$tabname}.paperId=Paper.paperId"];
                for ($i = 2; $i < count($value); ++$i) {
                    if ($value[$i])
                        $joiners[] = "(" . str_replace("{}", $tabname, $value[$i]) . ")";
                }
                $q .= "\n    " . $value[0] . " " . $value[1] . " as " . $tabname
                    . " on (" . join("\n        and ", $joiners) . ")";
            }
        }
        $q .= "\n    where {$filter}\n    group by Paper.paperId";

        //Conf::msg_debugt($q);
        //error_log($q);
        //Conf::msg_debugt(json_encode($this->_qe->debug_json()));
        //error_log(json_encode($this->_qe->debug_json()));

        // actually perform query
        $result = $this->conf->qe_raw($q);
        if ($result instanceof Dbl_Result && $result->is_error()) {
            // qe_raw returns a bare mysqli_result on success
            $this->error_at("database", "<0>Search failed because of a database error");
        }

        // only allowed to call PaperInfo::make_my() if the conflictType column exists
        if (!$sqi->has_column("conflictType")) {
            return PaperInfoSet::make_result($result, null, $this->conf);
        }
        return PaperInfoSet::make_result($result, $this->user);
    }

    private function _prepare() {
        if ($this->_matches !== null) {
            return;
        }
        $this->_matches = [];
        if ($this->limit() === "none") {
            return;
        }

        $qe = $this->main_term();
        //Conf::msg_debugt(json_encode($qe->debug_json()));
        $old_overrides = $this->user->add_overrides(Contact::OVERRIDE_CONFLICT);

        // collect papers
        $rowset = $this->_prepare_rowset($qe);

        // filter papers
        $thqe = $this->_then_term;
        $this->_then_map = [];
        if ($qe->get_float("hl")) {
            $this->_highlight_map = [];
        }
        foreach ($rowset as $row) {
            if ($this->user->can_view_paper($row)
                && $this->_limit_qe->test($row, null)
                && (!$this->_need_pretest || $qe->pretest($row, null) !== false)
                && $qe->test($row, null)) {
                $this->_matches[] = $row->paperId;
                $this->_then_map[$row->paperId] = $thqe ? $thqe->_last_group() : 0;
                if ($this->_highlight_map !== null
                    && ($hls = $qe->highlight_list($row)) !== []) {
                    $this->_highlight_map[$row->paperId] = $hls;
                }
            }
        }

        // add deleted papers explicitly listed by number (e.g. action log)
        if ($this->_allow_deleted) {
            $nterms = 200;
            $this->_add_deleted_papers($qe, $nterms);
        } else if ($this->_warn_missing
                   && ($missing = $this->_check_missing_papers($qe))) {
            $this->_warn_missing_papers($missing);
        }

        $this->user->set_overrides($old_overrides);
    }

    /** @return list<int> */
    function paper_ids() {
        $this->_prepare();
        return $this->_matches;
    }

    /** @return bool */
    function nontrivial_sort() {
        return $this->_req_sort
            || $this->_req_scoresort
            || $this->sort_field_list()
            || $this->_then_term;
    }

    /** @return ?string */
    function requested_sort() {
        return $this->_req_sort;
    }

    /** @return ?string */
    function requested_score_sort() {
        return $this->_req_scoresort;
    }

    /** @return list<int> */
    function sorted_paper_ids() {
        $this->_prepare();
        if ($this->_sorted_matches === null && $this->nontrivial_sort()) {
            $pl = new PaperList("empty", $this, ["sort" => true]);
            $this->_sorted_matches = $pl->paper_ids();
        }
        return $this->_sorted_matches ?? $this->_matches;
    }

    /** @return ?Then_SearchTerm */
    function then_term() {
        $this->main_term();
        return $this->_then_term;
    }

    /** @param ?SearchExpr $a
     * @param bool $top
     * @return array{int,int} */
    private static function strip_show_atom($a, $top) {
        if (!$a
            || ($a->kword
                && in_array($a->kword, ["show", "hide", "view", "edit", "sort", "showsort", "editsort"], true))) {
            return [0, 0];
        }
        if ($a->op && $a->op->type === "(" && $top && ($ch = $a->child[0] ?? null)) {
            return self::strip_show_atom($ch, true);
        }
        if (!$a->kword && $a->op && !$a->op->unary()) {
            $pos1 = $pos2 = null;
            foreach ($a->child as $ch) {
                $span = self::strip_show_atom($ch, false);
                if ($span[0] >= $span[1]) {
                    continue;
                }
                if ($pos1 === null || $pos1 > $span[0]) {
                    $pos1 = $span[0];
                }
                if ($pos2 === null || $pos2 < $span[1]) {
                    $pos2 = $span[1];
                }
            }
            if ($pos1 !== null) {
                return [$pos1, $pos2];
            }
        }
        return [$a->kwpos1, $a->pos2];
    }

    /** @param string $q
     * @return string */
    private static function strip_show($q) {
        $splitter = new SearchParser($q, 0, strlen($q));
        $span = self::strip_show_atom($splitter->parse_expression(), true);
        return $span[0] < $span[1] ? substr($q, $span[0], $span[1] - $span[0]) : "";
    }

    /** @return list<TagAnno> */
    function group_anno_list() {
        if (($ng = $this->ngroups()) <= 1) {
            $h = $this->_qe->get_float("legend");
            return $h ? [TagAnno::make_legend($h)] : [];
        }
        $gs = [];
        for ($i = 0; $i !== $ng; ++$i) {
            $ch = $this->_then_term->group_head_term($i);
            $srchstr = $ch->source_subquery($this->q);
            if ($ch->get_float("view") || str_starts_with($srchstr, "(")) {
                $srchstr = self::strip_show($srchstr);
            }
            $h = $ch->get_float("legend");
            $ta = TagAnno::make_legend($h ?? $srchstr);
            $ta->set_prop("search", $srchstr);
            $gs[] = $ta;
        }
        return $gs;
    }

    /** @param int $pid
     * @return ?int */
    function paper_group_index($pid) {
        $this->_prepare();
        return $this->_then_map[$pid] ?? null;
    }

    /** @return int */
    function ngroups() {
        $then = $this->then_term();
        return $then ? $then->ngroups() : 1;
    }

    /** @return list<SearchTerm> */
    function group_slice_terms() {
        if (($ng = $this->ngroups()) === 1) {
            return [$this->_qe];
        }
        if ($this->_group_slice_terms === null) {
            $this->_group_slice_terms = [];
            for ($g = 0; $g !== $ng; ++$g) {
                $this->_group_slice_terms[] = $this->_qe->group_slice_term($g);
            }
        }
        return $this->_group_slice_terms;
    }

    /** @param ?int $group
     * @return SearchTerm */
    function group_slice_term($group) {
        if ($group === null) {
            return $this->main_term();
        }
        return ($this->group_slice_terms())[$group] ?? $this->_qe;
    }

    /** @return array<int,int> */
    function groups_by_paper_id() {
        $this->_prepare();
        return $this->_then_map;
    }

    /** @return ?array<int,list<string>> */
    function highlights_by_paper_id() {
        $this->_prepare();
        return $this->_highlight_map;
    }

    /** @return list<ViewCommand> */
    function view_commands() {
        return $this->main_term()->view_commands();
    }

    /** @return list<string> */
    private function sort_field_list() {
        $r = [];
        foreach ($this->main_term()->view_commands() as $svc) {
            if ($svc->is_sort())
                $r[] = $svc->keyword;
        }
        return $r;
    }

    /** @param callable(int):bool $callback
     * @return void */
    function restrict_match($callback) {
        $m = [];
        foreach ($this->paper_ids() as $pid) {
            if (call_user_func($callback, $pid))
                $m[] = $pid;
        }
        $this->_matches = $m;
        $this->_sorted_matches = null;
    }

    /** @return bool */
    function test(PaperInfo $prow) {
        $old_overrides = $this->user->add_overrides(Contact::OVERRIDE_CONFLICT);
        $x = $this->user->can_view_paper($prow)
            && $this->_limit_qe->test($prow, null)
            && $this->main_term()->test($prow, null);
        $this->user->set_overrides($old_overrides);
        return $x;
    }

    /** @return bool */
    function test_review(PaperInfo $prow, ReviewInfo $rrow) {
        $old_overrides = $this->user->add_overrides(Contact::OVERRIDE_CONFLICT);
        $x = $this->user->can_view_paper($prow)
            && $this->_limit_qe->test($prow, $rrow)
            && $this->main_term()->test($prow, $rrow);
        $this->user->set_overrides($old_overrides);
        return $x;
    }

    /** @return array<string,mixed>|false */
    function simple_search_options() {
        // must request main_term first because that might reset _limit_qe
        $queryOptions = [];
        if ($this->_matches === null
            && $this->main_term()->simple_search($queryOptions)
            && $this->_limit_qe->simple_search($queryOptions)) {
            return $queryOptions;
        }
        return false;
    }

    /** @return string|false */
    function alternate_query() {
        if ($this->q !== ""
            && $this->q[0] !== "#"
            && preg_match('/\A' . TAG_REGEX . '\z/', $this->q)
            && $this->user->can_view_tag_somewhere($this->q)
            && in_array($this->limit(), ["s", "all", "r"], true)) {
            if ($this->q[0] === "~") {
                return "#{$this->q}";
            }
            $pset = $this->conf->paper_set(["where" => "exists (select * from PaperTag where tag='" . sqlq($this->q) . "' and paperId=Paper.paperId)", "tags" => true, "limit" => "limit 30", "where_safe" => true], $this->user);
            foreach ($pset as $prow) {
                if ($this->user->can_view_paper($prow)
                    && $this->user->can_view_tag($prow, $this->q))
                    return "#{$this->q}";
            }
        }
        return false;
    }

    /** @return string */
    function default_limited_query() {
        if ($this->user->isPC
            && $this->_limit_override <= 0
            && $this->limit() !== ($this->user->can_view_some_incomplete() ? "active" : "s")) {
            return self::canonical_query($this->q, "", "", $this->_qt, $this->conf, $this->limit());
        }
        return $this->q;
    }

    /** @return string */
    function encoded_query_params() {
        $encq = urlencode($this->q);
        $x = "q={$encq}&t={$this->_limit_qe->named_limit}";
        if ($this->_qt !== "n") {
            $x .= "&qt={$this->_qt}";
        }
        if ($this->_reviewer_user) {
            $x .= "&reviewer=" . urlencode($this->_reviewer_user->email);
        }
        return $x;
    }

    /** @param array<string,mixed> $args
     * @param int $flags
     * @return string */
    function url_site_relative_raw($args = [], $flags = 0) {
        $basepage = $this->_urlbase ?? "search";
        $xargs = [];
        if (!array_key_exists("q", $args)
            && ($this->q !== "" || $basepage === "search")) {
            $xargs["q"] = $this->q;
        }
        $xargs["t"] = $this->_limit_qe->named_limit;
        if ($this->_qt !== "n") {
            $xargs["qt"] = $this->_qt;
        }
        if ($this->_reviewer_user) {
            $xargs["reviewer"] = $this->_reviewer_user->email;
        }
        $xargs = array_merge($xargs, $this->_urlbase_args ?? [], $args);
        return $this->conf->hoturl($basepage, $xargs, Conf::HOTURL_SITEREL | $flags);
    }

    /** @return string */
    function description($listname) {
        $is_re_me = $this->query_is_re_me();
        if ($listname) {
            $lx = $this->conf->_($listname);
        } else {
            $limit = $this->limit();
            if ($is_re_me && in_array($limit, ["r", "s", "active"], true)) {
                $limit = "r";
            }
            $lx = self::limit_description($this->conf, $limit);
        }
        if ($this->q === ""
            || ($is_re_me && $this->limit() === "s")
            || ($is_re_me && $this->limit() === "active")) {
            return $lx;
        } else if (str_starts_with($this->q, "au:")
                   && strlen($this->q) <= 36
                   && $this->main_term() instanceof Author_SearchTerm) {
            return "{$lx} by " . ltrim(substr($this->q, 3));
        } else if (strlen($this->q) <= 24
                   || $this->main_term() instanceof Tag_SearchTerm) {
            return "{$this->q} in {$lx}";
        }
        return "{$lx} search";
    }

    /** @param string $listid
     * @return ?array<string,string> */
    static function unparse_listid($listid) {
        if (!preg_match('/\Ap\/([^\/]+)\/([^\/]*)(?:|\/([^\/]*))\z/', $listid, $m)) {
            return null;
        }
        $args = ["q" => urldecode($m[2]), "t" => $m[1]];
        if (isset($m[3]) && $m[3] !== "") {
            foreach (explode("&", $m[3]) as $arg) {
                if (str_starts_with($arg, "sort=")) {
                    $args["sort"] = urldecode(substr($arg, 5));
                } else if (str_starts_with($arg, "qt=")) {
                    $args["qt"] = urldecode(substr($arg, 3));
                } else if (str_starts_with($arg, "forceShow=")) {
                    $args["forceShow"] = urldecode(substr($arg, 10));
                } else {
                    // XXX `reviewer`
                    error_log(caller_landmark() . ": listid includes {$arg}");
                }
            }
        }
        return $args;
    }

    /** @param list<int> $ids
     * @param ?string $listname
     * @param array{sort?:string,forceShow?:1} $args
     * @return SessionList */
    function create_session_list_object($ids, $listname, $args) {
        $encq = urlencode($this->q);
        $listid = "p/{$this->_limit_qe->named_limit}/{$encq}";

        $rest = [];
        if ($this->_qt !== "n") {
            $rest[] = "qt={$this->_qt}";
        }
        if ($this->_reviewer_user) {
            $rest[] = "reviewer=" . urlencode($this->_reviewer_user->email);
        }
        $sort = $args["sort"] ?? $this->_req_sort ?? "";
        if ($sort !== "") {
            $rest[] = "sort=" . urlencode($sort);
        }
        $scoresort = $args["scoresort"] ?? $this->_req_scoresort ?? "";
        if ($scoresort !== "") {
            $rest[] = "scoresort=" . urlencode($scoresort);
        }
        if (!empty($rest)) {
            $listid .= "/" . join("&", $rest);
        }

        $args["q"] = null;
        return (new SessionList($listid, $ids, $this->description($listname)))
            ->set_urlbase($this->url_site_relative_raw($args, Conf::HOTURL_NO_DEFAULTS))
            ->set_highlight(!!$this->field_highlighters());
    }

    /** @return SessionList */
    function session_list_object() {
        return $this->create_session_list_object($this->sorted_paper_ids(), null, []);
    }

    /** @return list<string> */
    function highlight_tags() {
        $hv = new Tags_SearchVisitor;
        $this->main_term()->visit($hv);
        $ht = $hv->list();
        $tagger = null;
        foreach ($this->sort_field_list() as $s) {
            if (preg_match('/\A(?:\#|tag:\s*|tagval:\s*)(\S+)\z/', $s, $m)) {
                $tagger = $tagger ?? new Tagger($this->user);
                if (($tag = $tagger->check_syntax($m[1]))) {
                    $ht[] = $tag;
                }
            }
        }
        return array_values(array_unique($ht));
    }


    /** @return Highlight_SearchVisitor */
    private function highlighters(SearchTerm $t) {
        $this->_highlighters = $this->_highlighters ?? new WeakMap;
        if (!isset($this->_highlighters[$t])) {
            $sv = new Highlight_SearchVisitor;
            $t->visit($sv);
            $this->_highlighters[$t] = $sv;
        }
        return $this->_highlighters[$t];
    }

    /** @return bool */
    function has_field_highlighter($field) {
        return $this->highlighters($this->main_term())->has($field);
    }

    /** @param ?int $group
     * @return array<string,TextPregexes> */
    function field_highlighters($group = null) {
        return $this->highlighters($this->group_slice_term($group))->map();
    }

    /** @param ?int $group
     * @return ?TextPregexes */
    function field_highlighter($field, $group = null) {
        return $this->highlighters($this->group_slice_term($group))->get($field);
    }


    /** @return string */
    static function limit_description(Conf $conf, $t, ...$args) {
        $text = self::$search_type_descriptions[$t] ?? null;
        if ($text === null) {
            $text = "Limit “{$t}”";
        }
        return $conf->_c("search_type", $text, ...$args);
    }

    /** @param ?string $reqtype
     * @return list<string> */
    static function viewable_limits(Contact $user, $reqtype = null) {
        if ($reqtype !== null && $reqtype !== "") {
            $reqtype = (Limit_SearchTerm::canonical_names($user->conf, $reqtype))[0] ?? null;
        }
        $ts = [];
        if ($reqtype === "viewable") {
            $ts[] = "viewable";
        }
        if ($user->isPC) {
            $ts[] = "s";
            if ($reqtype === "accepted"
                || ($user->conf->has_any_accepted()
                    && $user->can_view_some_standard_decision())) {
                $ts[] = "accepted";
            }
        }
        if ($user->is_reviewer()) {
            $ts[] = "r";
        }
        if ($user->has_outstanding_review()
            || ($user->is_reviewer() && $reqtype === "rout")) {
            $ts[] = "rout";
        }
        if ($user->isPC) {
            if ($user->is_requester() || $reqtype === "req") {
                $ts[] = "req";
            }
            if ($user->is_discussion_lead() || $reqtype === "lead") {
                $ts[] = "lead";
            }
            if (($user->privChair ? $user->conf->has_any_manager() : $user->is_manager())
                || $reqtype === "admin") {
                $ts[] = "admin";
            }
            if ($reqtype === "alladmin") {
                $ts[] = "alladmin";
            }
        }
        if ($user->is_author() || $reqtype === "a") {
            $ts[] = "a";
        }
        if ($reqtype === "ar") {
            $ts[] = "ar";
        }
        if ($user->can_view_some_incomplete()) {
            $ts[] = "active";
        }
        if ($user->privChair) {
            $ts[] = "all";
        }
        if ($reqtype && !in_array($reqtype, $ts, true)) {
            $ts[] = $reqtype;
        }
        return $ts;
    }

    /** @param list<string> $limits
     * @param ?string $reqtype
     * @return string */
    static function default_limit(Contact $user, $limits, $reqtype = null) {
        if ($reqtype && in_array($reqtype, $limits, true)) {
            return $reqtype;
        } else if (in_array("active", $limits, true)
                   && $user->conf->can_pc_view_some_incomplete()) {
            return "active";
        }
        return $limits[0] ?? "";
    }

    /** Return the canonical name of search limit `$limit`, or `null` if
     * `$limit` is not a valid limit. An empty/null/`"default"` input returns
     * `"default"`.
     * @param ?string $limit
     * @return ?string */
    static function canonical_limit($limit, Contact $user) {
        if ($limit === null || $limit === "" || $limit === "default") {
            return "default";
        }
        return (Limit_SearchTerm::canonical_names($user->conf, $limit))[0] ?? null;
    }

    /** @return list<string> */
    static function viewable_manager_limits(Contact $user, $limit = null) {
        if (!$user->privChair) {
            return ["alladmin", "admin"];
        }
        $ts = [];
        if ($user->conf->has_any_manager()) {
            array_push($ts, "alladmin", "admin");
        }
        array_push($ts, "s", "accepted", "undecided", "all");
        if ($limit === "sa") {
            $ts[] = "sa";
        }
        return $ts;
    }

    /** @param list<string> $limits
     * @param string $selected
     * @return string */
    static function limit_selector(Conf $conf, $limits, $selected, $extra = []) {
        if ($extra["select"] ?? count($limits) > 1) {
            unset($extra["select"]);
            $sel_opt = [];
            foreach ($limits as $k) {
                $sel_opt[$k] = self::limit_description($conf, $k);
            }
            if (!isset($extra["aria-label"])) {
                $extra["aria-label"] = "Search collection";
            }
            return Ht::select("t", $sel_opt, $selected, $extra);
        }
        $t = Ftext::as(5, self::limit_description($conf, $selected), 0);
        if (isset($extra["id"])) {
            $t = '<span id="' . htmlspecialchars($extra["id"]) . "\">{$t}</span>";
        }
        return $t . Ht::hidden("t", $selected);
    }

    /** @param list<int> $ids
     * @return string */
    static function encode_id_search($ids) {
        if (count($ids) <= 50) {
            return join(" ", $ids);
        }
        return "pidcode:" . SessionList::encode_ids($ids);
    }
}
