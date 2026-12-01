<?php
// hotcrpmailer.php -- HotCRP mail template manager
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class HotCRPMailPreparation extends MailPreparation {
    /** @var ?PaperInfo */
    public $prow;
    /** @var int */
    public $recipient_class = 0;
    /** @var bool */
    public $reviewer_recipient = false;
    /** @var bool */
    public $administrator_recipient = false;
    /** @var int */
    public $paper_expansions = 0;
    /** @var int */
    public $combination_type = 0;
    /** @var bool */
    public $fake = false;
    /** @var array<int,true> */
    public $listed_reviews = [];
    /** @var bool */
    private $_paper_specific = false;

    /** @param Conf $conf
     * @param ?Contact $recipient */
    function __construct($conf, $recipient) {
        parent::__construct($conf, $recipient);
    }
    /** Return true if this mail’s template references a paper-specific
     * keyword.
     * @return bool */
    function paper_specific() {
        return $this->_paper_specific;
    }
    /** @return $this */
    function mark_paper_specific() {
        $this->_paper_specific = true;
        return $this;
    }
    /** @param MailPreparation $p
     * @return bool */
    function can_merge($p) {
        return parent::can_merge($p)
            && $p instanceof HotCRPMailPreparation
            && $this->combination_type === $p->combination_type
            && (($this->combination_type === HotCRPMailer::COMBINE_GROUP
                 && !$this->paper_expansions
                 && !$p->paper_expansions)
                || ($this->recipient_class === $p->recipient_class
                    && ($this->recipient_class !== 0
                        || !$this->paper_expansions)
                    && $this->combination_type !== 0
                    && $this->prow === $p->prow
                    && $this->mutually_visible_recipients($p))
                || ($this->recipient_class === $p->recipient_class
                    && $this->has_same_recipients($p)));
    }
    /** Return true unless merging would show a paper's reviewers identities
     * they may not see.
     * @param HotCRPMailPreparation $p
     * @return bool */
    private function mutually_visible_recipients($p) {
        if ($this->recipient_class !== HotCRPMailer::RCLASS_REVIEWER
            || !$this->prow) {
            return true;
        }
        foreach ($this->recipients() as $ui) {
            foreach ($p->recipients() as $uj) {
                if ($ui->contactId !== $uj->contactId
                    && (!$this->prow->can_view_review_identity_of($uj->contactId, $ui)
                        || !$this->prow->can_view_review_identity_of($ui->contactId, $uj))) {
                    return false;
                }
            }
        }
        return true;
    }
    /** @param MailPreparation $p
     * @return $this */
    function merge($p) {
        parent::merge($p);
        if ($p instanceof HotCRPMailPreparation) {
            $this->listed_reviews += $p->listed_reviews;
        }
        return $this;
    }
    function finalize() {
        parent::finalize();
        if (preg_match('/\ADear (author|reviewer)(?:|s|\(s\))(?=[,;!.\s])/', $this->body, $m)) {
            $pl = count($this->recipients()) === 1 ? "" : "s";
            $this->body = "Dear {$m[1]}{$pl}" . substr($this->body, strlen($m[0]));
        }
    }
}

class HotCRPMailer extends Mailer {
    /** @var array<string,Contact|Author> */
    protected $contacts = [];
    /** @var Contact */
    protected $permreceiver;
    /** @var ContactPermissions */
    protected $permuser;
    /** @var ?MailRecipients */
    protected $recip_set;

    /** @var ?PaperInfo */
    protected $row;
    /** @var ?ReviewInfo */
    protected $rrow;
    /** @var bool */
    protected $rrow_unsubmitted = false;
    /** @var ?CommentInfo */
    protected $comment_row;
    /** @var ?int */
    protected $newrev_since;
    /** @var bool */
    protected $preview = false;
    /** @var bool */
    protected $sender_visible = false;
    /** @var int */
    public $combination_type = 0;
    /** @var ?string */
    protected $_unexpanded_paper_keyword;

    protected $_statistics = null;

    const RCLASS_NONE = 0;
    const RCLASS_AUTHOR = 1;
    const RCLASS_REVIEWER = 2;
    const RCLASS_ADMIN = 3;

    const COMBINE_NONE = 0;     // combine only identical recipients
    const COMBINE_PAPER = 1;    // combine across mutually-visible recipients
    const COMBINE_GROUP = 2;    // COMBINE_PAPER *and* combine if message has
                                // no paper-specific information



    /** @param ?Contact $recipient
     * @param array{prow?:PaperInfo,rrow?:ReviewInfo,requester_contact?:Contact,reviewer_contact?:Contact,other_contact?:Contact} $rest */
    function __construct(Contact $permsender, $recipient = null, $rest = []) {
        parent::__construct($permsender);
        $this->reset($recipient, $rest);
        if (isset($rest["combination_type"])) {
            $this->combination_type = $rest["combination_type"];
        }
    }

    /** @param ?Contact $recipient */
    function reset($recipient = null, $rest = []) {
        parent::reset($recipient, $rest);
        if ($recipient) {
            assert($recipient instanceof Contact);
            assert(!($recipient->overrides() & Contact::OVERRIDE_CONFLICT));
        }
        foreach (["requester", "reviewer", "other"] as $k) {
            $this->contacts[$k] = $rest["{$k}_contact"] ?? null;
        }
        $this->row = $rest["prow"] ?? null;
        assert(!$this->row || $this->row->paperId > 0);
        $this->rrow = $rest["rrow"] ?? null;
        $this->comment_row = $rest["comment_row"] ?? null;
        $this->newrev_since = $rest["newrev_since"] ?? null;
        $this->rrow_unsubmitted = !!($rest["rrow_unsubmitted"] ?? false);
        $this->preview = !!($rest["preview"] ?? false);
        assert($this->censor !== self::CENSOR_PREVIEW || $this->preview);
        $this->sender_visible = !!($rest["sender_visible"] ?? false);
        if (($rest["author_permission"] ?? false) && $this->row) {
            $this->permreceiver = $this->row->author_user();
        } else {
            $this->permreceiver = $this->recipient;
        }
        $this->_unexpanded_paper_keyword = null;
        // Infer reviewer contact from rrow/comment_row
        if (!$this->contacts["reviewer"]) {
            if ($this->rrow) {
                $this->contacts["reviewer"] = $this->rrow->reviewer();
            } else if ($this->comment_row) {
                $this->contacts["reviewer"] = $this->comment_row->commenter();
            }
        }
        // Create `permuser`. Bound the expansion by the sending user’s
        // permissions only if the sending user, or someone they chose, will
        // read this copy; a conference-configured cc/bcc is not their choice.
        if ($this->censor === self::CENSOR_PREVIEW || $this->sender_visible) {
            $this->permuser = ContactIntersection::make($this->permsender, $this->permreceiver);
        } else {
            $this->permuser = $this->permreceiver;
        }
        // Do not put passwords in email that is cc'd elsewhere
        if ((($rest["cc"] ?? null) || ($rest["bcc"] ?? null))
            && (!$this->censor || $this->censor === self::CENSOR_PREVIEW)) {
            $this->censor = self::CENSOR_ALL;
        }
    }

    /** @return $this */
    function set_recip_set(?MailRecipients $recip_set) {
        $this->recip_set = $recip_set;
        return $this;
    }


    // expansion helpers
    private function _expand_reviewer($type, $isbool) {
        if (!($c = $this->contacts["reviewer"])) {
            return false;
        }
        if ($this->row
            && $this->rrow
            && !$this->permuser->can_view_review_identity($this->row, $this->rrow)) {
            if ($isbool) {
                return false;
            } else if ($this->context == self::CONTEXT_EMAIL) {
                return "<hidden>";
            }
            return "Hidden for anonymous review";
        }
        return $this->expand_user($c, $type);
    }

    /** @return Tagger */
    private function tagger()  {
        return new Tagger($this->recipient);
    }

    private function get_reviews() {
        $old_overrides = $this->permreceiver->overrides();
        if ($this->conf->_au_seerev === null) { /* assume sender wanted to override */
            $this->permreceiver->add_overrides(Contact::OVERRIDE_AU_SEEREV);
        }
        assert(($old_overrides & contact::OVERRIDE_CONFLICT) === 0);

        if ($this->rrow) {
            $rrows = [$this->rrow];
        } else {
            $this->row->ensure_full_reviews();
            $rrows = $this->row->reviews_as_display();
        }

        $text = "";
        $rf = $this->conf->review_form();
        foreach ($rrows as $rrow) {
            // skip incomplete or nonviewable reviews
            if (($rrow->reviewStatus < ReviewInfo::RS_COMPLETED
                 && ($rrow !== $this->rrow || !$this->rrow_unsubmitted))
                || !$this->permuser->can_view_review($this->row, $rrow)) {
                continue;
            }
            // render
            if ($text !== "") {
                $text .= "\n\n*" . str_repeat(" *", 37) . "\n\n\n";
            }
            $flags = ReviewForm::UNPARSE_NO_TITLE;
            if ($this->preview) {
                $flags |= ReviewForm::UNPARSE_NO_AUTHOR_SEEN;
            }
            $text .= $rf->unparse_text($this->row, $rrow, $this->permuser, $flags);
        }

        $this->permreceiver->set_overrides($old_overrides);
        return $text;
    }

    private function get_comments($tag) {
        $old_overrides = $this->permreceiver->overrides();
        if ($this->conf->_au_seerev === null) { /* assume sender wanted to override */
            $this->permreceiver->add_overrides(Contact::OVERRIDE_AU_SEEREV);
        }
        assert(($old_overrides & Contact::OVERRIDE_CONFLICT) === 0);

        if ($this->comment_row) {
            $crows = [$this->comment_row];
        } else {
            $crows = $this->row->all_comments();
        }

        $crows = array_filter($crows, function ($crow) use ($tag) {
            if (!$this->permuser->can_view_comment($this->row, $crow)
                || ($tag && !$crow->has_tag($tag))) {
                return false;
            } else if (!$tag || $this->permsender->privChair) {
                return true;
            }
            return $this->permsender->can_view_comment_tags($this->row, $crow)
                && $this->permsender->can_view_tag($this->row, $tag);
        });

        $flags = ReviewForm::UNPARSE_NO_TITLE | ReviewForm::UNPARSE_TRUNCATE;
        if ($this->flowed) {
            $flags |= ReviewForm::UNPARSE_FLOWED;
        }
        $text = "";
        if (count($crows) > 1) {
            $text .= "Comments\n" . str_repeat("=", 75) . "\n";
        }
        foreach ($crows as $crow) {
            if ($text !== "") {
                $text .= "\n";
            }
            $text .= $crow->unparse_text($this->permuser, $flags);
        }

        $this->permreceiver->set_overrides($old_overrides);
        return $text;
    }

    /** @param Contact $user
     * @param ?int $review_round
     * @return string */
    private function get_assignments($user, $review_round) {
        $lines = [];
        $listed = [];
        foreach ($this->recip_set->paper_set(true) as $prow) {
            $any = false;
            foreach ($this->recip_set->reviews_for_recipient($prow, $user) as $rrow) {
                if ($review_round === null
                    || $rrow->reviewRound === $review_round) {
                    $any = true;
                    $listed[$rrow->reviewId] = true;
                }
            }
            if ($any) {
                $lines[] = "#{$prow->paperId} {$prow->title()}";
            }
        }
        // remember listed reviews; the mail tool marks them as notified
        if ($this->preparation instanceof HotCRPMailPreparation) {
            $this->preparation->listed_reviews += $listed;
        }
        return join("\n", $lines);
    }

    function kw_assignments($args, $isbool, $uf) {
        if (!$this->recip_set
            || !$this->recip_set->user->is_manager()) {
            return $isbool ? false : null;
        }
        $round = null;
        if ($args || isset($uf->match_data)) {
            $rname = trim(isset($uf->match_data) ? $uf->match_data[1] : $args);
            $round = $this->conf->round_number($rname);
            if ($round === null) {
                return $isbool ? false : null;
            }
        }
        $text = $this->get_assignments($this->recipient, $round);
        if ($text === "" && !$this->conf->time_review_open()) {
            // assigned reviews are ghosts until reviewing opens
            $this->warning("<5><a href=\"{}\">Reviewing is disabled</a>, so reviewers can’t see new assignments and {{{{{$uf->name}}}}} may be empty", new FmtArg(0, $this->conf->si("review_open")->hoturl(), 0));
        }
        return $text;
    }


    private function guess_reviewdeadline() {
        if ($this->rrow) {
            if (!$this->permuser->can_view_review_meta($this->row, $this->rrow)) {
                return null;
            }
            return $this->rrow->deadline_name();
        }
        if (!$this->recipient) {
            return null;
        }
        if ($this->row
            && ($rrows = $this->row->reviews_by_user($this->recipient))) {
            $rrow0 = $rrow1 = null;
            foreach ($rrows as $rrow) {
                if (($dl = $rrow->deadline())) {
                    if (!$rrow0 || $rrow0->deadline() > $dl) {
                        $rrow0 = $rrow;
                    }
                    if ($rrow->reviewStatus < ReviewInfo::RS_DELIVERED
                        && (!$rrow1 || $rrow1->deadline() > $dl)) {
                        $rrow1 = $rrow;
                    }
                }
            }
            if ($rrow0 || $rrow1) {
                return ($rrow1 ?? $rrow0)->deadline_name();
            }
        }
        if (!$this->recipient->isPC) {
            return null;
        }
        $bestdl = $bestdln = null;
        foreach ($this->conf->defined_rounds() as $i => $round_name) {
            $dln = "pcrev_soft" . ($i ? "_{$i}" : "");
            if (($dl = $this->conf->setting($dln))) {
                if (!$bestdl
                    || ($bestdl < Conf::$now
                        ? $dl < $bestdl || $dl >= Conf::$now
                        : $dl >= Conf::$now && $dl < $bestdl)) {
                    $bestdl = $dl;
                    $bestdln = $dln;
                }
            }
        }
        return $bestdln;
    }

    function kw_deadline($args, $isbool, $uf) {
        if ($uf->is_review) {
            if ($args === "pc" || $args === "ext") {
                $args .= "rev_soft";
            } else {
                $args = $this->guess_reviewdeadline();
            }
        } else if (!in_array($args, ["pcrev_soft", "extrev_soft", "pcrev_hard", "extrev_hard"], true)) {
            $args = null;
        }
        if (!$args) {
            return $isbool ? false : null;
        }
        $t = $this->conf->setting($args);
        if ($t === null && str_starts_with($args, "extrev_")) {
            $t = $this->conf->setting("pcrev_" . substr($args, 7));
        }
        $t = $t ?? 0;
        if ($isbool) {
            return $t > 0;
        } else if ($args) {
            return $this->conf->unparse_time_long($t);
        }
        return null;
    }

    function kw_statistic($args, $isbool, $uf) {
        if ($uf->statindex === 1
            && !$this->permsender->privChair
            && !$this->permsender->can_view_all_decision()) {
            return null;
        }
        if ($this->_statistics === null) {
            $this->_statistics = $this->conf->count_submitted_accepted();
        }
        return $this->_statistics[$uf->statindex];
    }

    function kw_reviewercontact($args, $isbool, $uf) {
        if ($uf->match_data[1] === "REVIEWER") {
            if (($x = $this->_expand_reviewer($uf->match_data[2], $isbool)) !== false) {
                return $x;
            }
        } else if (($u = $this->contacts[strtolower($uf->match_data[1])])) {
            return $this->expand_user($u, $uf->match_data[2]);
        }
        return $isbool ? false : null;
    }

    /** Keywords marked `"paper": true` expand only in mail about a paper. */
    protected function check_keyword($uf, $name) {
        if (!($uf->paper ?? false)) {
            return true;
        }
        if ($this->preparation instanceof HotCRPMailPreparation) {
            $this->preparation->mark_paper_specific();
        }
        return $this->kw_haspaper($uf, $name);
    }

    function kw_haspaper($uf = null, $name = null) {
        if ($this->row && $this->row->paperId > 0) {
            if ($this->preparation
                && $this->preparation instanceof HotCRPMailPreparation) {
                ++$this->preparation->paper_expansions;
            }
            return true;
        }
        $this->_unexpanded_paper_keyword = $name;
        return false;
    }

    function kw_hasreview() {
        return !!$this->rrow;
    }

    function kw_alert($args, $isbool) {
        if (!$args || !$this->recipient) {
            return null;
        }
        if (!$this->recipient->data("alerts")) {
            return $isbool ? false : "";
        }
        $ca = new ContactAlerts($this->recipient);
        $as = $ca->find_by_name($args);
        if (empty($as)) {
            return $isbool ? false : "";
        }
        $texts = [];
        foreach ($as as $a) {
            if ($this->censor && ($a->sensitive ?? false)) {
                $texts[] = "ALERT HIDDEN\n";
            } else if (($ml = $ca->message_list($a))) {
                $texts[] = MessageSet::feedback_text($ml);
            }
        }
        return join("\n", $texts);
    }

    function kw_title() {
        return $this->row->title;
    }
    function kw_titlehint() {
        if (($tw = UnicodeHelper::utf8_word_abbreviate($this->row->title, 40))) {
            return "\"{$tw}\"";
        }
        return "";
    }
    function kw_abstract() {
        return $this->row->abstract();
    }
    function kw_pid() {
        return $this->row->paperId;
    }
    function kw_authors($args, $isbool) {
        if (!$this->permuser->can_view_authors($this->row)) {
            return $isbool ? false : "Hidden for anonymous review";
        }
        $t = [];
        foreach ($this->row->author_list() as $au) {
            $t[] = $au->name(NAME_P|NAME_A);
        }
        if ($this->line_prefix !== ""
            && preg_match('/\A([ *]*)(Author(?:|s|\(s\)))(:\s*)\z/', $this->line_prefix, $m)) {
            $auo = $this->conf->option_by_id(PaperOption::AUTHORSID);
            $ti = $auo->title(new FmtArg("count", count($t)));
            if ($m[1] !== ""
                && ctype_space($m[1])
                && ($delta = strlen($ti) - strlen($m[2])) !== 0) {
                $m[1] = str_repeat(" ", max(strlen($m[1]) - $delta, 0));
            }
            $this->line_prefix = "{$m[1]}{$ti}{$m[3]}";
        }
        return join(";\n", $t);
    }
    function kw_authorviewcapability($args, $isbool) {
        $this->sensitive = true;
        if ($this->censor === self::CENSOR_ALL
            || ($this->conf->opt("authorSharing") ?? 0) < 0) {
            return "";
        }
        if (!$this->row
            || !$this->row->has_author($this->recipient)) {
            return null;
        }
        // Only an administrator of the submission may put an author-view link
        // in text they control; otherwise a sender could mint a token for a
        // paper they are not entitled to share.
        if (!$this->permsender->allow_admin($this->row)) {
            return null;
        }
        $tok = AuthorView_Capability::make($this->row);
        if ($tok === null) {
            return "";
        } else if (!$this->censor) {
            return "cap={$tok->salt}";
        } else if ($this->censor === self::CENSOR_PREVIEW) {
            return "cap=HIDDEN";
        }
        return null;
    }

    function kw_decision($args, $isbool) {
        $outcome = $this->row->outcome;
        if ($outcome !== 0
            && !$this->permsender->can_view_decision($this->row)
            && ($this->censor !== self::CENSOR_NONE
                || !$this->permsender->privChair)) {
            $outcome = 0;
        }
        if ($outcome === 0 && $isbool) {
            return false;
        }
        return $this->conf->decision_set()->get($outcome)->name;
    }

    function kw_tagvalue($args, $isbool, $uf) {
        $tag = isset($uf->match_data) ? $uf->match_data[1] : $args;
        $tag = $this->tagger()->check_syntax($tag, Tagger::NOVALUE | Tagger::NOPRIVATE);
        if (!$tag) {
            return null;
        }
        if (!$this->permsender->can_view_tag($this->row, $tag)) {
            if ($isbool) {
                return false;
            }
            $this->warning("<0>You aren’t allowed to view the ‘{$tag}’ tag for submission #{$this->row->paperId}");
            return "HIDDEN";
        }
        $value = $this->row->tag_value($tag);
        if ($value === null) {
            if ($isbool) {
                return false;
            }
            $this->warning("<0>Submission #{$this->row->paperId} has no ‘{$tag}’ tag");
            return "(none)";
        }
        if ($uf->session ?? false) {
            $ti = $this->conf->tags()->find($tag);
            $ta = $ti ? $ti->order_anno_search($value) : null;
            if ($isbool) {
                return $ta && !$ta->is_fencepost();
            }
            if (!$ta || $ta->is_fencepost()) {
                $this->warning("<0>Tag ‘{$tag}#{$value}’ is not a session tag");
                return "(none)";
            }
            $st = [];
            if (($title = $ta->prop("session_title") ? : $ta->heading)) {
                $st[] = "* Session: {$title}";
            }
            if (($time = $ta->prop("time"))) {
                $st[] = "* Session time: {$time}";
            }
            if (empty($st)) {
                $st[] = "(none)";
            }
            return join("\n", $st);
        }
        if ($isbool) {
            return true;
        }
        return (string) $value;
    }

    /** Expand a keyword naming a submission field. Other names yield a
     * keyword that never expands and isn’t paper-specific.
     * @param string $name
     * @param list<string> $m
     * @return object */
    static function paperfield_keyword_factory($name, XtParams $xtp, $fxt, $m) {
        $opt = $xtp->conf->options()->find($m[1]);
        if (!$opt || !$opt->published(FieldRender::CFMAIL)) {
            return (object) ["name" => $name, "expand_if" => false];
        }
        return (object) [
            "name" => $name, "match_data" => $m, "option" => $opt,
            "function" => "*kw_paperfield", "paper" => true
        ];
    }

    function kw_paperfield($args, $isbool, $uf) {
        if (!$this->permuser->can_view_option($this->row, $uf->option)) {
            return $isbool ? false : ($this->censor !== self::CENSOR_NONE ? "HIDDEN" : "");
        } else if (!($ov = $this->row->option_present($uf->option))) {
            return $isbool ? false : "";
        }
        $fr = new FieldRender(FieldRender::CFTEXT | FieldRender::CFMAIL, $this->permreceiver);
        $uf->option->render($fr, $ov);
        if ($isbool) {
            return ($fr->value ?? "") !== "";
        }
        return (string) $fr->value;
    }

    function kw_shepherd($args, $isbool, $uf) {
        $is_email = $this->context === self::CONTEXT_EMAIL
            || $uf->userx === "EMAIL";
        $cid = $this->row->shepherdContactId;
        if ($cid > 0
            && !$this->permsender->can_view_shepherd($this->row)
            && ($this->censor !== self::CENSOR_NONE
                || !$this->permsender->privChair)) {
            if ($isbool) {
                return false;
            }
            return $is_email ? "<hidden>" : "HIDDEN";
        } else if ($cid > 0
                   && ($u = $this->conf->user_by_id($cid, USER_SLICE))) {
            return $this->expand_user($u, $uf->userx);
        } else if ($isbool)  {
            return false;
        }
        return $is_email ? "<none>" : "(no shepherd assigned)";
    }
    function kw_reviewname($args) {
        $s = $args === "SUBJECT";
        if ($this->rrow && $this->rrow->reviewOrdinal) {
            return ($s ? "review #" : "Review #") . $this->row->paperId . unparse_latin_ordinal($this->rrow->reviewOrdinal);
        }
        return ($s ? "review" : "A review");
    }
    function kw_reviewid($args, $isbool) {
        if ($isbool && !$this->rrow) {
            return false;
        }
        return $this->rrow ? $this->rrow->reviewId : "";
    }
    function kw_reviewacceptor() {
        if (!$this->rrow || $this->censor === self::CENSOR_ALL) {
            return null;
        }
        $this->sensitive = true;
        if ($this->censor) {
            return "HIDDEN";
        } else if (($tok = ReviewAccept_Capability::make($this->rrow, true))) {
            return $tok->salt;
        }
        return null;
    }
    function kw_reviews() {
        return $this->get_reviews();
    }
    function kw_comments($args, $isbool) {
        $tag = null;
        if ($args === ""
            || ($tag = $this->tagger()->check_syntax($args, Tagger::NOVALUE))) {
            return $this->get_comments($tag);
        }
        return null;
    }


    function handle_unexpanded_keyword($kw, $xref) {
        if ($kw === $this->_unexpanded_paper_keyword) {
            return "<0>‘{$xref}’ keyword ignored because this mail isn’t linked to submissions or reviews";
        } else if (preg_match('/\AAUTHORVIEWCAPABILITY/', $kw)) {
            if ($this->row
                && $this->row->has_author($this->recipient)
                && !$this->permsender->allow_admin($this->row)) {
                return "<0>‘{$xref}’ keyword ignored because only administrators can send author-view links";
            }
            return "<0>‘{$xref}’ keyword ignored because this mail isn’t meant for submission authors";
        }
        return parent::handle_unexpanded_keyword($kw, $xref);
    }

    /** @return HotCRPMailPreparation */
    function prepare($template, $rest = []) {
        assert($this->recipient && $this->recipient->email);
        $prep = new HotCRPMailPreparation($this->conf, $this->recipient);
        if ($this->row && ($this->row->paperId ?? 0) > 0) {
            $prep->prow = $this->row;
            if ($this->row->has_author($this->recipient)) {
                $prep->recipient_class = HotCRPMailer::RCLASS_AUTHOR;
            } else if ($this->row->has_active_reviewer($this->recipient)) {
                $prep->recipient_class = HotCRPMailer::RCLASS_REVIEWER;
            } else if ($this->recipient->allow_admin($this->row)) {
                $prep->recipient_class = HotCRPMailer::RCLASS_ADMIN;
            }
        }
        $prep->combination_type = $this->combination_type;
        $this->populate_preparation($prep, $template, $rest);
        return $prep;
    }


    /** @param Contact $recipient
     * @return ?HotCRPMailPreparation */
    static function prepare_to($recipient, $template, $rest = []) {
        if ($recipient->is_dormant()) {
            return null;
        }
        $old_overrides = $recipient->remove_overrides(Contact::OVERRIDE_CONFLICT);
        $mailer = new HotCRPMailer($recipient->conf->root_user(), $recipient, $rest);
        $answer = $mailer->prepare($template, $rest);
        $recipient->set_overrides($old_overrides);
        return $answer;
    }

    /** @param Contact $recipient
     * @return bool */
    static function send_to($recipient, $template, $rest = []) {
        if (($prep = self::prepare_to($recipient, $template, $rest))) {
            $prep->send();
        }
        return !!$prep;
    }

    /** @param string $template
     * @param PaperInfo $row
     * @return bool */
    static function send_contacts($template, $row, $rest = []) {
        $preps = $aunames = [];
        $rest["prow"] = $row;
        $rest["combination_type"] = HotCRPMailer::COMBINE_PAPER;
        $rest["author_permission"] = true;
        foreach ($row->contact_followers() as $minic) {
            assert(empty($minic->review_tokens()));
            if (($p = self::prepare_to($minic, $template, $rest))) {
                $preps[] = $p;
                $aunames[] = $minic->name_h(NAME_EB);
            }
        }
        self::send_combined_preparations($preps);
        if (!empty($aunames) && ($user = $rest["confirm_message_for"] ?? null)) {
            '@phan-var-force Contact $user';
            if ($user->allow_view_authors($row)) {
                $m = $row->conf->_("<5>Notified {submission} contacts {:nblist}", $aunames);
            } else {
                $m = $row->conf->_("<0>Notified {submission} contact(s)");
            }
            $row->conf->success_msg($m);
        }
        return !empty($aunames);
    }

    /** @param PaperInfo $row */
    static function send_administrators($template, $row, $rest = []) {
        $preps = [];
        $rest["prow"] = $row;
        $rest["combination_type"] = HotCRPMailer::COMBINE_PAPER;
        foreach ($row->administrators() as $u) {
            if (($p = self::prepare_to($u, $template, $rest))) {
                $preps[] = $p;
            }
        }
        self::send_combined_preparations($preps);
    }
}
