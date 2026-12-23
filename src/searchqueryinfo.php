<?php
// searchqueryinfo.php -- HotCRP helper class for collecting search info
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class SearchQueryInfo {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $user;
    /** @var array<string,?list<string>> */
    public $tables = [];
    /** @var array<string,string> */
    public $columns = [];
    /** @var array<string,mixed> */
    public $query_options = [];
    /** @var 0|1|2 */
    private $context;
    private $_has_my_review = false;
    private $_has_review_signatures = false;
    private $_has_primary_document = false;
    /** @var list<ReviewField> */
    private $_review_scores;

    const CTX_REQUIRED = 0;
    const CTX_OPTIONAL = 1;
    const CTX_ANY = 2;

    /** @param 0|1|2 $ctx */
    function __construct(Contact $user, $ctx = self::CTX_ANY) {
        $this->conf = $user->conf;
        $this->user = $user;
        $this->context = $ctx;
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

    /** @param 0|1|2 $context */
    function restore_context($context) {
        $this->context = $context;
    }

    function init_search() {
        $this->tables["Paper"] = [];
        $this->add_column("paperId");
        // always include columns needed by rights machinery
        $this->add_column("timeSubmitted");
        $this->add_column("timeWithdrawn");
        $this->add_column("outcome");
        $this->add_column("leadContactId");
        $this->add_column("managerContactId");
        if ($this->conf->submission_blindness() === Conf::BLIND_OPTIONAL) {
            $this->add_column("blind");
        }
        if (!$this->user->allow_admin_all()) {
            $this->want_reviewer_columns();
        }
        if ($this->conf->rights_need_tags()
            || $this->conf->has_tracks() /* XXX probably only need check_track_view_sensitivity */) {
            $this->want_tags();
        }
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
     * @param ?string $expr */
    function add_column($name, $expr = null) {
        if (!isset($this->columns[$name])) {
            $expr = $expr ?? "Paper.{$name}";
            $this->columns[$name] = $expr;
            if (in_array($name, ["title", "authorInformation", "shepherdContactId", "timeAcceptNotified"], true)) {
                $this->query_options[$name] = true;
            }
        }
    }

    /** @return ?string */
    function conflict_table(Contact $user) {
        if ($user->contactXid > 0) {
            return $this->add_table("PaperConflict{$user->contactXid}", ["left join", "PaperConflict", "{}.contactId={$user->contactXid}"]);
        }
        return null;
    }

    function want_tags() {
        if (!isset($this->columns["paperTags"])) {
            $this->add_column("paperTags", "coalesce((select group_concat(' ', tag, '#', tagIndex separator '') from PaperTag force index (primary) where PaperTag.paperId=Paper.paperId), '')");
            $this->query_options["tags"] = true;
        }
    }

    function want_options() {
        if (!isset($this->columns["optionIds"])) {
            $this->columns["optionIds"] = "coalesce((select group_concat(PaperOption.optionId, '#', value) from PaperOption force index (primary) where paperId=Paper.paperId), '')";
            $this->query_options["options"] = true;
        }
    }

    function want_topics() {
        if ($this->conf->has_topics() && !isset($this->columns["topicIds"])) {
            $this->columns["topicIds"] = "coalesce((select group_concat(topicId) from PaperTopic force index (primary) where PaperTopic.paperId=Paper.paperId), '')";
            $this->query_options["topics"] = true;
        }
    }

    function want_reviewer_columns() {
        $this->_has_my_review = true;
    }

    function want_reviewSignatures() {
        if (!$this->_has_review_signatures) {
            $this->_has_review_signatures = true;
            $this->query_options["reviewSignatures"] = true;
        }
    }

    /** @param ReviewField $f */
    function want_review_field($f) {
        $this->want_reviewSignatures();
        if ($f->main_storage && !in_array($f, $this->_review_scores ?? [], true)) {
            $this->_review_scores[] = $f;
        }
        if (!in_array($f, $this->query_options["scores"] ?? [], true)) {
            $this->query_options["scores"][] = $f;
        }
    }

    function want_review_word_counts() {
        if (!isset($this->columns["reviewWordCountSignature"])) {
            $this->want_reviewSignatures();
            $this->add_column("reviewWordCountSignature", "coalesce((select group_concat(coalesce(reviewWordCount,'.') order by reviewId) from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId), '')");
            $this->query_options["reviewWordCounts"] = true;
        }
    }

    function want_comment_skeletons() {
        if (!isset($this->columns["commentSkeletonInfo"])) {
            $this->add_column("commentSkeletonInfo", "coalesce((select group_concat(commentId, ';', contactId, ';', commentType, ';', commentRound, ';', timeModified, ';', coalesce(commentTags,'') separator '|') from PaperComment where paperId=Paper.paperId), '')");
        }
    }

    function want_my_conflictType() {
        $ct = $this->conflict_table($this->user);
        $this->add_column("conflictType", $ct ? "{$ct}.conflictType" : "null");
    }

    function want_allConflictType() {
        if (!isset($this->columns["allConflictType"])) {
            $this->add_column("allConflictType", "coalesce((select group_concat(contactId, ' ', conflictType) from PaperConflict force index (paperId) where PaperConflict.paperId=Paper.paperId), '')");
            $this->query_options["allConflictType"] = true;
        }
    }

    function want_allReviewerPreference() {
        if (!isset($this->columns["allReviewerPreference"])) {
            $this->add_column("allReviewerPreference", "coalesce((select " . $this->conf->all_reviewer_preference_query() . " from PaperReviewPreference force index (primary) where PaperReviewPreference.paperId=Paper.paperId), '')");
            $this->query_options["allReviewerPreference"] = true;
        }
    }

    function want_primary_document() {
        if (!$this->_has_primary_document) {
            $this->_has_primary_document = true;
            // columns consumed by `PaperInfo::viewable_primary_document` and
            // `DocumentInfo::make_primary_document`
            $this->add_column("paperStorageId");
            $this->add_column("finalPaperStorageId");
            $this->add_column("mimetype");
            $this->add_column("sha1");
            $this->add_column("timestamp");
            $this->add_column("size");
            $this->add_column("pdfFormatStatus");
        }
    }

    /** @param string $name
     * @param mixed $value */
    function set_query_option($name, $value = true) {
        $this->query_options[$name] = $value;
    }

    function finish_reviewer_columns() {
        if ($this->_has_my_review) {
            $this->want_my_conflictType();
        }
        if ($this->_has_review_signatures) {
            $this->add_column("reviewSignatures", "coalesce((select " . ReviewInfo::review_signature_sql($this->conf, $this->_review_scores) . " from PaperReview r force index (primary) where r.paperId=Paper.paperId), '')");
        } else if ($this->_has_my_review) {
            if (isset($this->tables["MyReviews"])) {
                $this->add_column("myReviewPermissions", "coalesce(" . PaperInfo::my_review_permissions_sql("MyReviews.") . ", '')");
            } else if (($act_reviewer_sql = $this->user->act_reviewer_sql("PaperReview", false)) === "false") {
                $this->add_column("myReviewPermissions", "''");
            } else {
                $this->add_column("myReviewPermissions", "coalesce((select " . PaperInfo::my_review_permissions_sql() . " from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId and {$act_reviewer_sql} group by paperId), '')");
            }
        }
    }
}
