<?php
// contact.php -- HotCRP helper class representing system users
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

use TokenScope as TS, PaperContactInfo as PCI;

class ContactDecorations {
    /** Color classes for this reviewer
     * @var string */
    public $rn_classes;
    /** All color classes for this reviewer, including e.g. `dim` if disabled
     * @var ?string */
    public $ra_classes;
    /** Decorations for this reviewer, including role badges
     * @var string */
    public $decorations;

    /** @param string $rn_classes
     * @param ?string $ra_classes
     * @param string $decorations */
    function __construct($rn_classes, $ra_classes, $decorations) {
        $this->rn_classes = $rn_classes;
        $this->ra_classes = $ra_classes;
        $this->decorations = $decorations;
    }
}

abstract class ContactPermissions {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var int */
    public $contactId = 0;
    /** @var int */
    public $contactXid = 0;

    /** @return bool */
    abstract function is_chairlike();
    /** @return bool */
    abstract function is_admin(PaperInfo $prow);
    /** @return bool */
    abstract function implies_author_view(PaperInfo $prow);
    /** @return bool */
    abstract function can_view_authors(PaperInfo $prow);
    /** @param PaperOption $opt
     * @param 0|4 $override
     * @return bool */
    abstract function can_view_option(PaperInfo $prow, $opt, $override = 0);
    /** @return bool */
    abstract function is_my_review(?ReviewInfo $rrow);
    /** @param ?ReviewInfo $rrow
     * @param ?int $viewscore
     * @param int $flags
     * @return bool */
    abstract function can_view_review(PaperInfo $prow, $rrow, $viewscore = null, $flags = 0);
    /** @param ?ReviewInfo $rrow
     * @return bool */
    abstract function can_view_review_assignment(PaperInfo $prow, $rrow);
    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    abstract function can_view_review_identity(PaperInfo $prow, $rbase = null);
    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    abstract function can_view_review_meta(PaperInfo $prow, $rbase = null);
    /** @return int */
    abstract function view_score_bound(PaperInfo $prow, ReviewInfo $rrow);
    /** @param ?CommentInfo $crow
     * @return bool */
    abstract function is_my_comment(PaperInfo $prow, $crow);
    /** @return bool */
    abstract function can_view_comment(PaperInfo $prow, CommentInfo $crow, $textless = false);
    /** @return bool */
    abstract function can_view_comment_content(PaperInfo $prow, CommentInfo $crow);
    /** @return bool */
    abstract function can_view_comment_identity(PaperInfo $prow, CommentInfo $crow);
    /** @return bool */
    abstract function can_view_comment_time(PaperInfo $prow, CommentInfo $crow);
    /** @return bool */
    abstract function can_view_comment_tags(PaperInfo $prow, CommentInfo $crow);
    /** @return bool */
    abstract function can_view_manager(?PaperInfo $prow = null);
    /** @return bool */
    abstract function can_view_lead(?PaperInfo $prow);
    /** @return bool */
    abstract function can_view_shepherd(?PaperInfo $prow);
    /** @return bool */
    abstract function can_view_decision(PaperInfo $prow);
    /** @return bool */
    abstract function can_view_all_decision();
    /** @return bool */
    abstract function can_view_some_decision();
    /** @return bool */
    abstract function can_view_some_standard_decision();
    /** @return int */
    abstract function tag_perm_flags(?PaperInfo $prow);
    /** @param string $tag
     * @return bool */
    abstract function can_view_tag(?PaperInfo $prow, $tag);
}

final class Contact extends ContactPermissions implements JsonSerializable {
    /** @var int */
    static public $rights_version = 1;
    /** @var ?Contact
     * @readonly */
    static public $main_user;
    /** @var bool */
    static public $no_main_user = false;
    /** @var int */
    static public $next_xid = -2;

    // NB `conf`, `contactId`, `contactXid` are inherited from ContactPermissions

    /** @var int */
    public $contactDbId = 0;
    /** @var int */
    public $cdb_confid = 0; // nonzero iff this is a CDB user

    /** @var string
     * @readonly */
    public $email = "";
    /** @var string
     * @readonly */
    public $firstName = "";
    /** @var string
     * @readonly */
    public $lastName = "";
    /** @var ?string */
    public $unaccentedName;
    /** @var string
     * @readonly */
    public $affiliation = "";
    /** @var int */
    public $roles = 0;
    /** @var int */
    public $role_mask = self::ROLE_DBMASK;
    /** @var ?int */
    public $primaryContactId;
    /** @var ?string */
    public $contactTags;
    /** @var int */
    public $cflags = 0;

    /** @var int */
    public $_slice = 0;
    /** @var ?ContactSet */
    public $_row_set;

    const SLICEBIT_COLLABORATORS = 0x1;
    const SLICEBIT_PASSWORD = 0x2;
    const SLICEBIT_COUNTRY = 0x4;
    const SLICEBIT_ORCID = 0x8;
    const SLICEBIT_DEFAULTWATCH = 0x10;
    const SLICEBIT_PREFERREDEMAIL = 0x20;
    const SLICEBIT_REST = 0x40;
    const SLICE_MINIMAL = 0x7F;

    /** @var ?bool */
    public $nameAmbiguous;
    /** @var string */
    private $_sorter;
    /** @var ?int */
    private $_sortspec;
    /** @var ?int */
    public $pc_index;

    /** @var ?string */
    private $collaborators;
    /** @var ?string */
    private $collaboratorsOverflow;
    /** @var ?string */
    public $preferredEmail;
    /** @var ?string */
    private $country;
    /** @var ?string */
    private $orcid;
    /** @var ?string */
    private $phone;
    /** @var ?int */
    private $cdbRoles;

    public $demoSharing;
    public $demoBirthday;
    public $demoGender;
    public $demoEthnicity;
    public $demoAccess;

    /** @var string */
    private $password = "";
    /** @var int */
    private $passwordTime = 0;
    /** @var int */
    private $passwordUseTime = 0;
    /** @var false|null|Contact */
    private $_cdb_user = false;

    /** @var ?int */
    public $activity_at;
    /** @var int */
    private $lastLogin = 0;
    /** @var int */
    private $updateTime = 0;
    private $data;
    /** @var ?object */
    private $_jdata;
    const WATCH_REVIEW_EXPLICIT = 0x01; // only in PaperWatch, not defaultWatch
    const WATCH_REVIEW = 0x02;
    const WATCH_REVIEW_ALL = 0x04;
    const WATCH_REVIEW_MANAGED = 0x08;
    const WATCH_REVIEW_ANY = 0x0E; // REVIEW + REVIEW_ALL + REVIEW_MANAGED
    const WATCH_REVIEW_MASK = 0x0F;
    const WATCH_PAPER_NEWSUBMIT_ALL = 0x10;
    const WATCH_FINAL_UPDATE_ALL = 0x20;
    const WATCH_PAPER_REGISTER_ALL = 0x40;
    const WATCH_LATE_WITHDRAWAL_ALL = 0x80;
    /** @var int */
    public $defaultWatch = self::WATCH_REVIEW;

    /** @var ?array<int,int> */
    private $_topic_interest_map;
    /** @var array<int,ContactDecorations> */
    private $_name_decorations_map = [];
    /** @var ?int */
    private $_name_decorations_flags;

    // Roles (value matters, especially ROLE_PC)
    const ROLE_PC = 0x0001;             // DB+CDB: is PC?
    const ROLE_ADMIN = 0x0002;          // DB+CDB: is sysadmin?
    const ROLE_CHAIR = 0x0004;          // DB+CDB: is PC chair?
    const ROLE_UNLISTEDPC = 0x0008;     // DB+CDB: is PC, but off PC lists?
    const ROLE_ANYPC = 0x0009;          // PC | UNLISTEDPC
    const ROLE_PCLIKE = 0x000F;         // any PC role (PC | ADMIN | CHAIR | UNLISTEDPC)
    const ROLE_AUTHOR = 0x0010;         // CDB: is author?
    const ROLE_REVIEWER = 0x0020;       // CDB: is reviewer?
    const ROLE_HASAPP = 0x0040;         // DB+CDB: some OAuth client existed
    // (conservative: client ⟹ HASAPP, but HASAPP + no current client is ok)
    const ROLE_REQUESTER = 0x0080;      // is review requester?
    const ROLE_OUTSTANDING_REVIEW = 0x1000;
    const ROLE_METAREVIEWER = 0x2000;
    const ROLE_LEAD = 0x4000;
    const ROLE_MANAGER = 0x18000;
    const ROLE_TRACK_MANAGER = 0x8000;
    const ROLE_ASSIGNED_MANAGER = 0x10000;
    const ROLE_VIEW_SOME_REVIEW = 0x20000;
    const ROLE_VIEW_SOME_REVIEW_ID = 0x40000;
    const ROLE_OUTSTANDING_REQUEST = 0x80000;

    const ROLE_DBMASK = 0x004F;         // PCLIKE | HASAPP
    const ROLE_CDBMASK = 0x007F;        // DBMASK | AUTHOR | REVIEWER
    const ROLE_AUREMASK = 0x00B0;       // AUTHOR | REVIEWER | REQUESTER

    // tags every account has by role, rather than by assignment
    // (keep in sync with the "pc-tags" suggestion builder in script.js)
    const ROLE_TAGS = ["pc", "listedpc", "unlistedpc", "bot"];

    /** @var bool */
    public $isPC = false;
    /** @var bool */
    public $privChair = false;
    /** @var bool */
    private $_root_user = false;
    /** @var int */
    private $_session_roles = 0;
    /** @var ?associative-array<int,int> */
    private $_conflict_types;
    /** @var ?int */
    private $_dangerous_track_mask;
    /** @var ?int */
    private $_has_approvable;
    /** @var ?int */
    private $_can_view_pc;
    /** @var int */
    private $_rights_version = 0;
    /** @var int */
    public $tracker_kiosk_state = 0;
    /** @var ?array<string,mixed> */
    private $_capabilities;
    /** @var ?list<int> */
    private $_review_tokens;
    const OVERRIDE_CONFLICT = 1;
    const OVERRIDE_TAG_CHECKS = 2;
    const OVERRIDE_EDIT_CONDITIONS = 4;
    const OVERRIDE_AU_SEEREV = 8;
    const OVERRIDE_SCOPE = 16;
    /** @var int */
    private $_overrides = 0;
    /** @var ?array<int,bool> */
    public $hidden_papers;

    const ACTIVATED_YES = 1;            // is this user activated?
    const ACTIVATED_ACTAS = 2;          // is this user an actas user?
    const ACTIVATED_TOKEN = 4;          // is this user using a bearer token?
    const ACTIVATED_BOT = 8;            // does this user identify as a bot?
    const ACTIVATED_TYPE_MASK = 0xF;
    const ACTIVATED_UINDEX_SHIFT = 8;
    /** @var int */
    private $_activated = 0;
    // $_scope: scope of this request. Scope object identity is linked to
    // permission state; if $hidden_papers, $_capabilities, or $_review_tokens
    // are set, then $_scope MUST be non-null, and contact objects with the
    // same identity ($contactId) but different permissions MUST have distinct
    // TokenScope objects.
    /** @var ?TokenScope */
    private $_scope;
    /** @var ?ContactCounter */
    private $_ucounter;
    // $_admin_base_user: base authenticated user in case of actas
    /** @var ?Contact */
    private $_admin_base_user;
    // defaults for hoturl
    /** @var ?array<string,string> */
    private $_hoturl_defaults;

    /** @var ?non-empty-list<AuthorMatcher> */
    private $_aucollab_matchers;
    /** @var ?TextPregexes */
    private $_aucollab_general_pregexes;
    /** @var ?PaperInfoSet */
    private $_authored_papers;

    /** @var ?array */
    private $_mod_undo; /* aka _old_prop */

    /** @var ?PaperContactInfo */
    private $_last_rights;
    /** @var ?PaperInfo */
    private $_last_rights_paper;
    /** @var ?int */
    private $_last_rights_version;

    // Per-paper DB information, usually null
    public $conflictType;
    public $myReviewPermissions;
    public $paperId;

    const CF_UDISABLED = 0x1;        // disabled on this conference
    const CF_PLACEHOLDER = 0x2;      // has never signed in
    const CF_ROLEDISABLED = 0x4;     // (NOT DB) disabled by disableNonPC
    const CF_DELETED = 0x8;          // deleted
    const CF_GDISABLED = 0x10;       // disabled everywhere (in contactdb)
    const CF_UNCONFIRMED = 0x20;     // email not confirmed
    const CF_SECURITYLOCK = 0x40;    // security lock
    // Security lock means no password changes, no new tokens
    const CF_PRIMARY = 0x80;         // primary account, has linked accounts
    const CF_NEANONASCII = 0x100;    // name+email+affiliation isn't ASCII
    const CF_BOT = 0x200;            // bot: driven by a program, not a person

    const CFM_DISABLEMENT = 0x1F;    // effectively disabled:
                // UDISABLED | PLACEHOLDER | ROLEDISABLED | DELETED | GDISABLED
    const CFM_DB = ~0x4;             // stored on disk (~ROLEDISABLED)
    const CFM_PLACEHOLDER = 0xA;     // PLACEHOLDER | DELETED
                // (used to distinguish true placeholders from deleted users)

    const PROP_LOCAL = 0x01;
    const PROP_CDB = 0x02;
    const PROP_SLICE = 0x04;
    const PROP_DATA = 0x08;
    const PROP_NULL = 0x10;
    const PROP_STRING = 0x20;
    const PROP_INT = 0x40;
    const PROP_BOOL = 0x80;
    const PROP_STRINGLIST = 0x100;
    const PROP_SIMPLIFY = 0x200;
    const PROP_NAME = 0x1000;
    const PROP_NOUPDATECDB = 0x2000;
    const PROP_UPDATE = 0x4000;
    const PROP_IMPORT = 0x8000;
    const PROP_SPECIAL = 0x10000;
    const PROP_OVERFLOWABLE = 0x20000;
    static public $props = [
        "email" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_SLICE,
        "firstName" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_SLICE | self::PROP_NAME | self::PROP_UPDATE | self::PROP_IMPORT,
        "lastName" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_SLICE | self::PROP_NAME | self::PROP_UPDATE | self::PROP_IMPORT,
        "preferredEmail" => self::PROP_LOCAL | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_IMPORT,
        "affiliation" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_SLICE | self::PROP_UPDATE | self::PROP_IMPORT,
        "phone" => self::PROP_LOCAL | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE | self::PROP_IMPORT,
        "country" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE | self::PROP_IMPORT,
        "orcid" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE | self::PROP_IMPORT,
        "password" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_STRING | self::PROP_NOUPDATECDB,
        "passwordTime" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_INT | self::PROP_NOUPDATECDB,
        "passwordUseTime" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_INT | self::PROP_NOUPDATECDB,
        "collaborators" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_NULL | self::PROP_STRING | self::PROP_UPDATE | self::PROP_IMPORT | self::PROP_OVERFLOWABLE,
        "updateTime" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_INT | self::PROP_NOUPDATECDB,
        "lastLogin" => self::PROP_LOCAL | self::PROP_INT,
        "defaultWatch" => self::PROP_LOCAL | self::PROP_INT,
        "primaryContactId" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_INT | self::PROP_SLICE | self::PROP_NOUPDATECDB,
        "roles" => self::PROP_LOCAL | self::PROP_INT | self::PROP_SLICE | self::PROP_SPECIAL,
        "cdbRoles" => self::PROP_LOCAL | self::PROP_INT,
        "contactTags" => self::PROP_LOCAL | self::PROP_NULL | self::PROP_STRING | self::PROP_SLICE,
        "cflags" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_INT | self::PROP_SLICE | self::PROP_NOUPDATECDB | self::PROP_SPECIAL,
        "address" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_DATA | self::PROP_NULL | self::PROP_STRINGLIST | self::PROP_SIMPLIFY | self::PROP_UPDATE,
        "city" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_DATA | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE,
        "state" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_DATA | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE,
        "zip" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_DATA | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE,
        "theme" => self::PROP_LOCAL | self::PROP_CDB | self::PROP_DATA | self::PROP_NULL | self::PROP_STRING | self::PROP_SIMPLIFY | self::PROP_UPDATE | self::PROP_IMPORT
    ];

    static public $prop_max_length = [
        "firstName" => 120, "lastName" => 120, "affiliation" => 2048,
        "email" => 120, "preferredEmail" => 120, "orcid" => 64, "phone" => 64,
        "country" => 256, "collaborators" => 32768
    ];

    /** @param Conf $conf */
    private function __construct($conf) {
        $this->conf = $conf;
    }

    function __clone() {
        // a clone must not share rights cached for the original
        if ($this->_scope) {
            $this->_scope = clone $this->_scope;
        }
        $this->_last_rights = null;
    }

    /** @return Contact */
    static function make(Conf $conf) {
        return self::make_email_cflags($conf, "", self::CF_UNCONFIRMED);
    }

    /** @param ?string $email
     * @param int $cflags
     * @return Contact */
    static function make_email_cflags(Conf $conf, $email, $cflags) {
        $u = new Contact($conf);
        $u->contactXid = self::$next_xid--;
        // @phan-suppress-next-line PhanAccessReadOnlyProperty
        $u->email = $email ?? "";
        $u->cflags = $cflags;
        $u->set_roles_properties();
        return $u;
    }

    /** @param ?string $email
     * @return Contact */
    static function make_email(Conf $conf, $email) {
        return self::make_email_cflags($conf, $email, self::CF_UNCONFIRMED);
    }

    /** @param ?string $email
     * @return Contact */
    static function make_placeholder(Conf $conf, $email = null) {
        return self::make_email_cflags($conf, $email, self::CF_PLACEHOLDER | self::CF_UNCONFIRMED);
    }

    /** @param int $contactId
     * @return Contact */
    static function make_deleted(Conf $conf, $contactId) {
        $u = new Contact($conf);
        $u->contactId = $contactId;
        $u->contactXid = $contactId > 0 ? $contactId : self::$next_xid--;
        // @phan-suppress-next-line PhanAccessReadOnlyProperty
        $u->email = "<deleted>";
        $u->cflags = self::CF_DELETED;
        $u->set_roles_properties();
        return $u;
    }

    /** @param ?string $email
     * @return Contact */
    static function make_cdb_email(Conf $conf, $email) {
        $u = self::make_email_cflags($conf, $email, self::CF_UNCONFIRMED);
        $u->cdb_confid = $conf->cdb_confid();
        return $u;
    }

    /** @param array{contactId?:int,email?:string,given_name?:string,firstName?:string,first?:string,family_name?:string,lastName?:string,last?:string,name?:string,affiliation?:string,disabled?:void,disablement?:int} $args
     * @return Contact
     * @suppress PhanAccessReadOnlyProperty */
    static function make_keyed(Conf $conf, $args) {
        // email, firstName, lastName, affiliation, disablement, contactId:
        // the importable properties
        $u = new Contact($conf);
        $u->contactId = $args["contactId"] ?? 0;
        $u->contactXid = $u->contactId > 0 ? $u->contactId : self::$next_xid--;
        $u->email = convert_to_utf8(trim($args["email"] ?? ""));
        $u->firstName = convert_to_utf8($args["given_name"] ?? $args["firstName"] ?? $args["first"] ?? "");
        $u->lastName = convert_to_utf8($args["family_name"] ?? $args["lastName"] ?? $args["last"] ?? "");
        if (isset($args["name"])
            && $u->firstName === ""
            && $u->lastName === "") {
            [$u->firstName, $u->lastName, $unused] = Text::split_name(convert_to_utf8($args["name"]));
        }
        $u->affiliation = convert_to_utf8(simplify_whitespace($args["affiliation"] ?? ""));
        // enforce length limits now; `$u` might be used (e.g., mailed) unsaved
        foreach (["firstName", "lastName", "affiliation"] as $prop) {
            if (strlen($u->$prop) > self::$prop_max_length[$prop]) {
                $u->$prop = UnicodeHelper::utf8_truncate($u->$prop, self::$prop_max_length[$prop]);
            }
        }
        if (isset($args["orcid"])
            && strlen($args["orcid"]) <= 25
            && preg_match('/\A\s*+[-0-9X]*+\??\s*+\z/i', $args["orcid"])) {
            $u->orcid = trim($args["orcid"]);
        }
        if (isset($args["country"])
            && ctype_alpha($args["country"])
            && strlen($args["country"]) <= 3) {
            $u->country = $args["country"];
        }
        if (isset($args["preferredEmail"])
            && $conf->require_preferred_email()
            && ($preferred_email = trim($args["preferredEmail"])) !== ""
            && validate_email($preferred_email)) {
            $u->preferredEmail = $preferred_email;
        }
        $u->cflags = ($args["disablement"] ?? 0) | self::CF_UNCONFIRMED;
        if (!is_usascii($u->firstName . $u->lastName . $u->affiliation)) {
            $u->cflags |= self::CF_NEANONASCII;
        }
        $u->set_roles_properties();
        return $u;
    }

    /** @return Contact
     * @suppress PhanAccessReadOnlyProperty */
    static function make_root_user(Conf $conf) {
        $u = new Contact($conf);
        $u->contactXid = self::$next_xid--;
        $u->email = "rootuser";
        $u->roles = self::ROLE_PC | self::ROLE_CHAIR;
        $u->_root_user = true;
        $u->_dangerous_track_mask = 0;
        $u->set_roles_properties();
        $u->_cdb_user = null;
        return $u;
    }

    /** @param mysqli_result|Dbl_Result $result
     * @return ?Contact */
    static function fetch($result, Conf $conf) {
        if (($u = $result->fetch_object("Contact", [$conf]))) {
            $u->fetch_incorporate();
            $u->set_roles_properties();
            $u->contactXid = $u->contactId ? : self::$next_xid--;
        }
        return $u;
    }

    private function fetch_incorporate() {
        $this->contactId = (int) $this->contactId;
        $this->contactDbId = (int) $this->contactDbId;
        $this->cdb_confid = (int) $this->cdb_confid;
        if ($this->contactId > 0) {
            assert($this->cdb_confid === 0);
        } else {
            assert($this->contactId === 0 && $this->contactDbId > 0);
            if ($this->cdb_confid === 0) {
                $this->cdb_confid = -1;
            }
        }

        // handle slice properties
        $this->role_mask = (int) ($this->role_mask ?? self::ROLE_DBMASK);
        $this->roles = (int) $this->roles;
        $this->cflags = (int) $this->cflags;
        if (isset($this->primaryContactId)) {
            $this->primaryContactId = (int) $this->primaryContactId;
        }
        $this->_slice = (int) $this->_slice;

        // handle collaborators property
        if (isset($this->collaboratorsOverflow)) {
            $this->collaborators = $this->collaboratorsOverflow;
            $this->collaboratorsOverflow = null;
        }

        // handle unsliced properties
        if ($this->_slice === 0) {
            foreach (self::$props as $prop => $shape) {
                if (($shape & (self::PROP_SLICE | self::PROP_DATA | self::PROP_STRING)) !== 0
                    || !isset($this->$prop)) {
                    continue;
                } else if (($shape & self::PROP_INT) !== 0) {
                    $this->$prop = (int) $this->$prop;
                } else {
                    assert(($shape & self::PROP_BOOL) !== 0);
                    $this->$prop = (bool) $this->$prop;
                }
            }
        }

        if ($this->activity_at === null && $this->lastLogin !== 0) {
            $this->activity_at = (int) $this->lastLogin;
        }
        $this->_cdb_user = false;
    }

    private function set_roles_properties() {
        // see also ConfInvariants::generate_cdb_roles
        $this->_session_roles = ($this->_session_roles & ~self::ROLE_DBMASK)
            | ($this->roles & self::ROLE_DBMASK);
        $this->isPC = ($this->roles & self::ROLE_PCLIKE) !== 0;
        $this->privChair = ($this->roles & (self::ROLE_ADMIN | self::ROLE_CHAIR)) !== 0;
        if ($this->isPC || !$this->conf->disable_non_pc()) {
            $this->cflags &= ~self::CF_ROLEDISABLED;
        } else {
            $this->cflags |= self::CF_ROLEDISABLED;
        }
    }

    /** @suppress PhanAccessReadOnlyProperty
     * @deprecated */
    static function set_main_user(?Contact $user) {
        Contact::$main_user = $user;
    }


    /** @param object $x
     * @param bool $import_all */
    function unslice_using($x, $import_all = false) {
        if ($import_all) {
            $shapemask = self::PROP_LOCAL | self::PROP_DATA;
            $wantshape = self::PROP_LOCAL;
        } else if ($this->cdb_confid === 0) {
            $shapemask = self::PROP_LOCAL | self::PROP_DATA | self::PROP_SLICE;
            $wantshape = self::PROP_LOCAL;
        } else {
            $shapemask = self::PROP_CDB | self::PROP_DATA | self::PROP_SLICE;
            $wantshape = self::PROP_CDB;
        }
        foreach (self::$props as $prop => $shape) {
            if (($shape & $shapemask) !== $wantshape) {
                continue;
            }
            if (($shape & self::PROP_OVERFLOWABLE) !== 0) {
                $value = $x->{"{$prop}Overflow"} ?? $x->$prop;
            } else {
                $value = $x->$prop;
            }
            if ($value === null || ($shape & self::PROP_STRING) !== 0) {
                $this->$prop = $value;
            } else if (($shape & self::PROP_INT) !== 0) {
                $this->$prop = (int) $value;
            } else {
                assert(($shape & self::PROP_BOOL) !== 0);
                $this->$prop = (bool) $value;
            }
        }
        // unaccentedName and activity_at are special
        if ($wantshape === self::PROP_LOCAL) {
            $this->unaccentedName = $x->unaccentedName;
            $this->activity_at = $this->lastLogin;
        }
        if ($import_all) {
            $this->contactId = $this->contactXid = $x->contactId;
            $this->cdb_confid = $this->contactDbId = 0;
        }
        $this->data = $x->data;
        $this->_jdata = null;
        $this->_slice = 0;
    }

    function unslice() {
        if ($this->_slice !== 0) {
            assert(($this->cdb_confid !== 0 ? $this->contactDbId : $this->contactId) > 0);
            $this->conf->unslice_user($this);
        }
    }


    /** @return string */
    function collaborators() {
        if (($this->_slice & self::SLICEBIT_COLLABORATORS) !== 0) {
            assert($this->cdb_confid === 0);
            $set = $this->_row_set ?? ContactSet::make_singleton($this);
            foreach ($set as $u) {
                $u->collaborators = $u->collaboratorsOverflow = null;
                $u->_slice &= ~self::SLICEBIT_COLLABORATORS;
            }
            $co = $this->conf->sversion >= 323 ? "collaboratorsOverflow" : "null collaboratorsOverflow";
            $result = $this->conf->qe("select contactId, collaborators, {$co} from ContactInfo where contactId?a", $set->user_ids());
            while (($row = $result->fetch_row())) {
                $u = $set->get(intval($row[0]));
                $u->collaborators = $row[2] ?? $row[1];
            }
            $result->close();
        }
        return $this->collaborators ?? "";
    }

    /** @return Generator<AuthorMatcher> */
    function collaborator_generator() {
        return AuthorMatcher::make_collaborator_generator($this->collaborators(), Author::USER_COLLABORATOR_INDEX);
    }

    /** @return string */
    function country_code() {
        if (($this->_slice & self::SLICEBIT_COUNTRY) !== 0) {
            $this->unslice();
        }
        return $this->country ?? "";
    }

    /** @return string */
    function country_name() {
        return Countries::code_to_name($this->country_code());
    }

    /** @return ?string */
    function phone() {
        if ($this->_slice !== 0) {
            $this->unslice();
        }
        return $this->phone;
    }

    /** @return string */
    function decorated_orcid() {
        if (($this->_slice & self::SLICEBIT_ORCID) !== 0) {
            $this->unslice();
        }
        return $this->orcid ?? "";
    }

    /** @return string */
    function orcid() {
        $o = $this->decorated_orcid();
        return strlen($o) > 19 ? substr($o, 0, 19) : $o;
    }

    /** @return string */
    function confirmed_orcid() {
        $o = $this->decorated_orcid();
        if (strlen($o) <= 19) {
            return $o;
        } else if ($o[19] !== "?") {
            return substr($o, 0, 19);
        } else {
            return "";
        }
    }


    // A sort specification is an integer divided into units of 3 bits.
    // A unit of 1 === first, 2 === last, 3 === email, 4 === affiliation.
    // Least significant bits === most important sort.

    const SORTSPEC_FIRST = 0321;
    const SORTSPEC_LAST = 0312;

    /** @param ?string ...$args
     * @return int */
    static function parse_sortspec(Conf $conf, ...$args) {
        $r = $seen = $shift = 0;
        while (!empty($args)) {
            $w = array_shift($args);
            if ($w === "name") {
                array_unshift($args, $conf->sort_by_last ? "given_name" : "family_name");
                $w = $conf->sort_by_last ? "family_name" : "given_name";
            }
            if ($w === "given_name" || $w === "first" || $w === "firstName") {
                $bit = 1;
            } else if ($w === "family_name" || $w === "last" || $w === "lastName") {
                $bit = 2;
            } else if ($w === "email") {
                $bit = 3;
            } else if ($w === "affiliation") {
                $bit = 4;
            } else {
                $bit = 0;
            }
            if ($bit !== 0 && ($seen & (1 << $bit)) === 0) {
                $seen |= 1 << $bit;
                $r |= $bit << $shift;
                $shift += 3;
            }
        }
        if ($r === 0) { // default
            $r = $conf->sort_by_last ? self::SORTSPEC_LAST : self::SORTSPEC_FIRST;
        } else if (($seen & 016) === 002) { // first -> first last email
            $r |= 032 << $shift;
        } else if (($seen & 016) === 004) { // last -> last first email
            $r |= 031 << $shift;
        } else if (($seen & 010) === 0) { // always add email
            $r |= 03 << $shift;
        }
        return $r;
    }

    /** @param int $sortspec
     * @return string */
    static function unparse_sortspec($sortspec) {
        if ($sortspec === 0321 || $sortspec === 0312) {
            return $sortspec === 0321 ? "given_name" : "family_name";
        } else {
            $r = [];
            while ($sortspec !== 0 && ($sortspec !== 03 || empty($r))) {
                $bit = $sortspec & 7;
                $sortspec >>= 3;
                if ($bit >= 1 && $bit <= 4) {
                    $r[] = (["given_name", "family_name", "email", "affiliation"])[$bit - 1];
                }
            }
            return join(" ", $r);
        }
    }

    /** @param Contact|Author $c
     * @param int $sortspec
     * @return string */
    static function make_sorter($c, $sortspec) {
        if (!($c instanceof Contact) && !($c instanceof Author)) {
            error_log(debug_string_backtrace());
        }
        $r = [];
        $first = $c->firstName;
        $von = "";
        while ($sortspec !== 0) {
            $bit = $sortspec & 7;
            $sortspec >>= 3;
            if ($bit === 1) {
                $s = $first . $von;
                $first = $von = "";
            } else if ($bit === 2) {
                $s = $c->lastName;
                if ($first !== "" && ($m = Text::analyze_von($s))) {
                    $s = $m[1];
                    $von = " " . $m[0];
                }
            } else if ($bit === 3) {
                $s = $c->email;
            } else if ($bit === 4) {
                $s = $c->affiliation;
            } else {
                $s = "";
            }
            if ($s !== "") {
                if ($bit !== 3 && !ctype_alpha($s)) {
                    $s = trim(preg_replace('/(?:[()\[\]{}".\s]|“|”)+/', " ", $s));
                }
                $r[] = $s;
            }
        }
        if ($von !== "") {
            $r[] = $von;
        }
        return join(" \x00 ", $r);
    }

    /** @param Contact|Author $c
     * @param int $sortspec
     * @return string */
    static function get_sorter($c, $sortspec) {
        if ($c instanceof Contact) {
            if ($c->_sortspec !== $sortspec) {
                $c->_sorter = self::make_sorter($c, $sortspec);
                $c->_sortspec = $sortspec;
            }
            return $c->_sorter;
        }
        return self::make_sorter($c, $sortspec);
    }


    // initialization

    /** @param Qrequest|Qsession $qreq
     * @return list<string> */
    static function session_emails($qreq) {
        $qs = $qreq instanceof Qsession ? $qreq : $qreq->qsession();
        if (($us = $qs->get("us")) !== null) {
            return $us;
        } else if (($u = $qs->get("u")) !== null) {
            return [$u];
        }
        return [];
    }

    /** @param Qrequest|Qsession $qreq
     * @return list<string>
     * @deprecated */
    static function session_users($qreq) {
        return self::session_emails($qreq);
    }

    /** @param Qrequest|Qsession $qreq
     * @param string $email
     * @return int */
    static function session_index_by_email($qreq, $email) {
        if (!$email) {
            return -1;
        }
        foreach (self::session_emails($qreq) as $i => $u) {
            if (strcasecmp($u, $email) === 0) {
                return $i;
            }
        }
        return -1;
    }

    /** Return a Contact for this user acting as the user identified by `$x`
     * (an email, a user ID, or `admin`). Returns `$this` if `$x` identifies
     * this user (or is empty or null), and null if `$x` identifies no one or
     * acting as another user is not allowed. Acting as another user requires
     * site administrator privilege and `actas` general scope.
     *
     * The returned Contact carries the act-as restrictions: it cannot see
     * papers on which this user is walled off by another administrator, its
     * base user is `$this`, and it has `$this`’s token scope (whose subset
     * selectors continue to be evaluated as `$this`).
     *
     * @param null|int|string $x
     * @return ?Contact */
    function actas_user($x) {
        // translate to email
        if ($x === null || $x === "" || $x === "admin") {
            return $this;
        }
        if ((is_int($x) || ctype_digit($x))
            && ($uid = stoi($x)) > 0) {
            $acct = $this->conf->user_by_id($uid);
            $email = $acct ? $acct->email : "";
        } else {
            $email = $x;
        }
        if (strcasecmp($email, $this->email) === 0) {
            return $this;
        } else if ($email === ""
                   || !$this->privChair
                   || $this->is_dormant()
                   || !$this->scope_allows(TokenScope::S_ACTAS)) {
            return null;
        }

        // new account must exist
        $u = $this->conf->fresh_user_by_email($email);
        if (!$u && validate_email($email)) {
            $u = $this->conf->fresh_cdb_user_by_email($email);
            if (!$u && $this->conf->opt("debugShowSensitiveEmail")) {
                $u = Contact::make_email($this->conf, $email)->store();
            }
        }
        if (!$u) {
            return null;
        }

        // cannot turn into a manager of conflicted papers
        if ($this->conf->setting("papermanager")) {
            $result = $this->conf->qe("select paperId from Paper join PaperConflict using (paperId) where managerContactId!=0 and managerContactId!=? and PaperConflict.contactId=? and conflictType>" . CONFLICT_MAXUNCONFLICTED, $this->contactXid, $this->contactXid);
            // XXX should also consider setting papers that this user cannot
            // administer because of tracks
            while (($row = $result->fetch_row())) {
                $u->hidden_papers[(int) $row[0]] = false;
            }
            Dbl::free($result);
        }

        $u->_activated |= self::ACTIVATED_YES
            | self::ACTIVATED_ACTAS
            | ($this->_activated & self::ACTIVATED_TOKEN);
        $u->_admin_base_user = $this;
        $u->_hoturl_defaults["actas"] = $u->email;
        $u->set_scope($this->_scope);
        return $u;
    }

    function set_bearer_authorized() {
        $this->_activated |= self::ACTIVATED_TOKEN;
    }

    function set_acting_bot() {
        $this->_activated |= self::ACTIVATED_BOT;
    }

    /** @param Qrequest $qreq
     * @param bool $signin
     * @return Contact */
    function activate($qreq, $signin, $userindex = 0) {
        $this->_activated |= self::ACTIVATED_YES
            | ($userindex << self::ACTIVATED_UINDEX_SHIFT);

        // Handle actas requests
        if ($qreq->actas && $signin && $this->email) {
            $actas = $qreq->actas;
            unset($qreq->actas, $_GET["actas"], $_POST["actas"]);
            $actasuser = $this->actas_user($actas);
            if ($actasuser && $actasuser !== $this) {
                $qreq->set_gsession("last_actas", $actasuser->email);
                return $actasuser->activate($qreq, true, $userindex);
            } else if (!$actasuser && $this->is_bearer_authorized()) {
                // bearer tokens reject invalid `actas`
                if ($this->scope_allows(TokenScope::S_ACTAS)) {
                    $jr = JsonResult::make_error(403, "<0>Not permitted to act as another user");
                } else {
                    $jr = JsonResult::make_error(403, "<0>Acting as another user requires scope ‘actas’")
                        ->set_header($this->conf->www_authenticate_header("insufficient_scope", $qreq, TokenScope::S_ACTAS));
                }
                $jr->complete();
            }
        }

        // add capabilities from request
        if (isset($qreq->cap)) {
            $this->apply_capability_text($qreq->cap);
            unset($qreq->cap, $_GET["cap"], $_POST["cap"]);
        }

        // add review tokens from session
        if (($rtokens = $qreq->csession("rev_tokens"))) {
            foreach ($rtokens as $t) {
                $this->_review_tokens[] = (int) $t;
            }
            $this->update_my_rights();
        }

        // print, resave, and/or gc named saved messages
        if (($cmsgs = $qreq->csession("msgs"))) {
            foreach ($cmsgs as $mx) {
                if (is_array($mx)
                    && is_string($mx[0] ?? null)
                    && is_int($mx[1] ?? null)) {
                    Conf::msg_on($this->conf, $mx[0], $mx[1]);
                }
            }
            $qreq->unset_csession("msgs");
        }
        $this->conf->activate_smsgs($qreq);

        // maybe auto-create a user
        if (($this->_activated & self::ACTIVATED_ACTAS) === 0
            && $this->email) {
            $this->activate_placeholder(
                ($this->_activated & self::ACTIVATED_TYPE_MASK) === self::ACTIVATED_YES,
                $this
            );
            if ($qreq->csession("trueuser_author_check")) {
                $qreq->unset_csession("trueuser_author_check");
            }
        }

        // maybe set up the shared contacts database
        if ($this->conf->opt("contactdbDsn")
            && $this->has_account_here()
            && $this->cdbRoles !== $this->cdb_roles()) {
            $this->update_cdb();
        }

        // check forceShow
        $this->_overrides = 0;
        if (($fs = $qreq->forceShow) !== null
            && friendly_boolean($fs) !== false
            && $this->is_manager()) {
            $this->_overrides |= self::OVERRIDE_CONFLICT;
        }

        // record this site’s URL for email on an administrator’s first visit
        if ($this->privChair
            && !$this->is_bearer_authorized()
            && $this->conf->safe_baseurl() === null) {
            SiteURL_SettingParser::record_site_url($this);
        }

        return $this;
    }

    /** @return ContactCounter */
    function contact_counter() {
        if ($this->cdb_confid !== 0) {
            return $this->contact_counter_for(true, $this->contactDbId);
        }
        return $this->contact_counter_for(false, $this->contactId);
    }

    /** @return ContactCounter */
    function contact_counter_for($is_cdb, $uid) {
        if (!$this->_ucounter) {
            $this->_ucounter = new ContactCounter($this->conf, $is_cdb, $uid);
        }
        return $this->_ucounter->find($is_cdb, $uid);
    }

    function invalidate_contact_counter() {
        $this->_ucounter = null;
    }

    /** @return int */
    function overrides() {
        return $this->_overrides;
    }

    /** @param int $overrides
     * @return int */
    function set_overrides($overrides) {
        $old_overrides = $this->_overrides;
        if (($overrides & self::OVERRIDE_CONFLICT) && !$this->is_manager()) {
            $overrides &= ~self::OVERRIDE_CONFLICT;
        }
        $this->_overrides = $overrides;
        if ($old_overrides !== $this->_overrides) {
            $this->_last_rights = null;
        }
        return $old_overrides;
    }

    /** @param int $overrides
     * @return int */
    function add_overrides($overrides) {
        return $this->set_overrides($this->_overrides | $overrides);
    }

    /** @param int $overrides
     * @return int */
    function remove_overrides($overrides) {
        return $this->set_overrides($this->_overrides & ~$overrides);
    }

    /** @return bool */
    function is_cdb_user() {
        return $this->cdb_confid !== 0;
    }

    /** @return \mysqli */
    function dblink() {
        return $this->is_cdb_user() ? $this->conf->contactdb() : $this->conf->dblink;
    }

    /** @return $this */
    function ensure_account_here() {
        assert($this->has_email());
        if (!$this->has_account_here() && !$this->is_root_user()) {
            $this->store();
        }
        return $this;
    }

    function invalidate_cdb_user() {
        $u = $this->_cdb_user ? : Contact::make_cdb_email($this->conf, $this->email);
        $this->conf->invalidate_user($u);
        $this->_cdb_user = false;
    }

    /** @return ?Contact */
    function cdb_user() {
        if ($this->cdb_confid !== 0) {
            assert($this->contactDbId !== 0 && $this->contactId <= 0);
            return $this;
        } else if ($this->_cdb_user !== false) {
            return $this->_cdb_user;
        }
        if ($this->conf->prefetch_cdb_user_by_email($this->email)
            && $this->_row_set) {
            foreach ($this->_row_set as $u) {
                if ($u->email)
                    $this->conf->prefetch_cdb_user_by_email($u->email);
            }
        }
        $this->_cdb_user = $this->conf->cdb_user_by_email($this->email);
        if ($this->_cdb_user && $this->contactId > 0) {
            $this->_cdb_user->contactXid = $this->contactId;
        }
        return $this->_cdb_user;
    }

    /** @return ?Contact */
    function ensure_cdb_user() {
        assert($this->has_email());
        if ($this->cdb_confid !== 0) {
            assert($this->contactDbId !== 0 && $this->contactId <= 0);
            return $this;
        }
        $u = $this->cdb_user();
        if (!$u
            && $this->conf->contactdb()
            && $this->has_email()
            && self::cdb_allows_email($this->email)) {
            $u = $this->_cdb_user = Contact::make_cdb_email($this->conf, $this->email);
            if ($this->contactId > 0) {
                $u->contactXid = $this->contactId;
            }
        }
        return $u;
    }

    function update_cdb_roles() {
        $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_ROLES);
    }

    static function update_cdb_roles_list(Conf $conf, $uids) {
        // author and reviewer status may have changed without a rights update
        self::update_rights();
        $role_updates = $role_deletes = [];
        $qstager = Dbl::make_multi_qe_stager($conf->dblink);
        foreach (array_unique($uids) as $uid) {
            $u = $conf->user_by_id($uid);
            $cu = $u ? $u->cdb_user() : null;
            if (!$cu
                || !self::cdb_allows_email($u->email)) {
                continue;
            }
            $r = $u->cdb_roles();
            if ($r === 0 && $cu->roles > 0) {
                $role_deletes[] = $cu->contactDbId;
                $cu->roles = 0;
            } else if ($r !== $cu->roles
                       || ($r !== 0 && (int) $cu->activity_at <= Conf::$now - 604800)) {
                $role_updates[] = [$cu->contactDbId, $conf->cdb_confid(), $r, Conf::$now];
                $cu->roles = $r;
                $cu->activity_at = Conf::$now;
            }
            if ($r !== $u->cdbRoles) {
                $qstager("update ContactInfo set cdbRoles=? where contactId=?", $r, $u->contactId);
                $u->cdbRoles = $r;
            }
        }
        $qstager(null);
        if (!empty($role_deletes)) {
            Dbl::qe($conf->contactdb(), "delete from Roles where contactDbId?a and confid=?",
                $role_deletes, $conf->cdb_confid());
        }
        if (!empty($role_updates)) {
            Dbl::qe($conf->contactdb(), "insert into Roles (contactDbId, confid, roles, activity_at) values ?v ?U
                on duplicate key update roles=?U(roles), activity_at=?U(activity_at)",
                $role_updates);
        }
    }

    /** @return bool */
    function update_cdb() {
        if (!$this->conf->contactdb()
            || !$this->has_account_here()
            || !self::cdb_allows_email($this->email)
            || $this->is_bot() /* defense in depth */) {
            return false;
        }

        $cdbur = $this->conf->fresh_cdb_user_by_email($this->email);
        $cdbux = $cdbur ?? Contact::make_cdb_email($this->conf, $this->email);
        foreach (self::$props as $prop => $shape) {
            if (($shape & self::PROP_CDB) !== 0
                && ($shape & self::PROP_NOUPDATECDB) === 0
                && ($value = $this->prop1($prop, $shape)) !== null
                && $value !== "") {
                $cdbux->set_prop($prop, $value, 1);
            }
        }
        if (!$cdbur && str_starts_with($this->password, " ")) {
            $cdbux->set_prop("password", $this->password);
            $cdbux->set_prop("passwordTime", $this->passwordTime);
            $cdbux->set_prop("passwordUseTime", $this->passwordUseTime);
        }
        if (($this->cflags & self::CFM_DISABLEMENT) === 0) {
            $cdbux->set_prop("cflags", $cdbux->cflags & ~Contact::CF_PLACEHOLDER);
        } else if (!$cdbur) {
            $cdbux->set_prop("cflags", $cdbux->cflags | Contact::CF_PLACEHOLDER);
        }
        if (($this->cflags & self::CF_UNCONFIRMED) === 0) {
            $cdbux->set_prop("cflags", $cdbux->cflags & ~Contact::CF_UNCONFIRMED);
        }
        $changed = false;
        if (!empty($cdbux->_mod_undo)) {
            assert($cdbux->cdb_confid !== 0);
            $cdbux->save_prop();
            $cdbur = $cdbux;
            $changed = true;
        }
        $this->_cdb_user = $cdbur;
        if (!$cdbur) {
            return false;
        }
        $this->update_cdb_roles();
        return $changed;
    }

    /** @return Contact */
    function populated_user() {
        if ($this->contactId <= 0 && $this->has_email()) {
            return $this->cdb_user() ?? $this;
        }
        return $this;
    }


    /** @return bool */
    function is_actas_user() {
        $m = self::ACTIVATED_YES | self::ACTIVATED_ACTAS;
        return ($this->_activated & $m) === $m;
    }

    /** @return Contact */
    function base_user() {
        return $this->_admin_base_user ?? $this;
    }

    /** @return bool */
    function is_bearer_authorized() {
        return ($this->_activated & self::ACTIVATED_TOKEN) !== 0;
    }

    /** @return bool */
    function is_empty() {
        return $this->contactId <= 0 && !$this->email && !$this->_capabilities;
    }

    /** @param string $email
     * @return bool */
    function owns_email($email) {
        return (string) $email !== "" && strcasecmp($email, $this->email) === 0;
    }

    /** @return bool */
    function is_disabled() {
        return ($this->cflags & self::CFM_DISABLEMENT & ~self::CF_PLACEHOLDER) !== 0;
    }

    /** @return bool */
    function is_dormant() {
        return ($this->cflags & self::CFM_DISABLEMENT) !== 0;
    }

    /** @return bool */
    function is_explicitly_disabled() {
        return ($this->cflags & self::CF_UDISABLED) !== 0;
    }

    /** @return bool */
    function is_placeholder() {
        return ($this->cflags & self::CFM_PLACEHOLDER) === self::CF_PLACEHOLDER;
    }

    /** @return bool */
    function is_deleted() {
        return ($this->cflags & self::CF_DELETED) !== 0;
    }

    /** @return bool */
    function is_bot() {
        return ($this->cflags & self::CF_BOT) !== 0;
    }

    /** @return bool */
    function is_acting_bot() {
        return ($this->cflags & self::CF_BOT) !== 0
            || ($this->_activated & self::ACTIVATED_BOT) !== 0;
    }

    /** @return bool */
    function contactdb_disabled() {
        $cdbu = $this->cdb_user();
        return $cdbu && ($cdbu->cflags & (self::CF_UDISABLED | self::CF_GDISABLED | self::CF_DELETED)) !== 0;
    }

    /** @return int */
    function disabled_flags() {
        return $this->cflags & self::CFM_DISABLEMENT;
    }

    /** @return bool */
    function is_unconfirmed() {
        return ($this->cflags & self::CF_UNCONFIRMED) !== 0;
    }

    /** @return bool */
    function allow_self_register() {
        // see also Conf::allow_user_self_register
        return $this->contactId > 0 /* already registered */
            || ((!$this->conf->disable_non_pc() || $this->isPC)
                && !$this->conf->opt("disableNewUsers"));
    }

    /** @param 'extrev'|'pc'|'import' $for
     * @return bool */
    function should_use_primary($for) {
        return $this->primaryContactId > 0
            && ($this->cflags & (self::CF_UDISABLED | self::CF_GDISABLED)) === 0
            && ($for !== "pc" || ($this->roles & self::ROLE_PCLIKE) === 0);
    }

    /** Return the address that mail to this user should use: the stored
     * preferred email where the site allows one, otherwise the email.
     * @return string */
    function delivery_email() {
        if (($this->preferredEmail ?? "") !== ""
            && $this->conf->require_preferred_email()) {
            return $this->preferredEmail;
        }
        return $this->email;
    }

    /** @param bool $self_requested
     * @return bool */
    function can_receive_mail($self_requested = false) {
        $disabled = self::CFM_DISABLEMENT;
        if ($self_requested) {
            $disabled &= ~self::CF_PLACEHOLDER;
        } else if (($this->cflags & self::CF_UNCONFIRMED) !== 0
                   && $this->conf->opt("sendEmailUnconfirmed") === false) {
            $disabled |= self::CF_UNCONFIRMED;
        }
        return ($this->cflags & ($disabled | self::CF_BOT)) === 0
            && self::is_plausible_email($this->delivery_email());
    }

    /** @return int */
    function session_index() {
        return $this->_activated > 0
            ? $this->_activated >> self::ACTIVATED_UINDEX_SHIFT
            : -1;
    }

    /** @param Qrequest $qreq
     * @param string $caller_id
     * @return AuthenticationChecker */
    function authentication_checker($qreq, $caller_id) {
        $class = $this->conf->opt("authenticationCheckerClass") ?? "AuthenticationChecker";
        return new $class($this, $qreq, $caller_id);
    }

    /** @param int $flags
     * @return string */
    function name($flags = 0) {
        if (($flags & NAME_S) !== 0 && $this->conf->sort_by_last) {
            $flags |= NAME_L;
        }
        if (($flags & NAME_P) !== 0 && $this->nameAmbiguous) {
            $flags |= NAME_E;
        }
        $name = Text::name($this->firstName, $this->lastName, $this->email, $flags);
        if (($flags & NAME_A) !== 0 && $this->affiliation !== "") {
            $name = Text::add_affiliation($name, $this->affiliation, $flags);
        }
        return $name;
    }

    /** @param int $flags
     * @return string */
    function name_h($flags = 0) {
        $name = htmlspecialchars($this->name($flags & ~NAME_A));
        if (($flags & NAME_A) !== 0 && $this->affiliation !== "") {
            $name = Text::add_affiliation_h($name, $this->affiliation, $flags);
        }
        return $name;
    }

    /** @param string $firstName
     * @param string $lastName
     * @param string $affiliation
     * @return string */
    static function make_searchable_name($firstName, $lastName, $affiliation) {
        if ($firstName !== "" && $lastName !== "") {
            $s = "{$firstName} {$lastName}";
        } else {
            $s = $firstName . $lastName;
        }
        if ($affiliation !== "") {
            $s = $s === "" ? "({$affiliation})" : "{$s} ({$affiliation})";
        }
        return $s;
    }

    /** @param string $firstName
     * @param string $lastName
     * @param string $affiliation
     * @return string */
    static function make_db_searchable_name($firstName, $lastName, $affiliation) {
        $n = self::make_searchable_name($firstName, $lastName, $affiliation);
        $n = strtolower(UnicodeHelper::deaccent($n));
        return UnicodeHelper::utf8_truncate(simplify_whitespace($n), 2048);
    }

    /** @return string */
    function searchable_name() {
        return self::make_searchable_name($this->firstName, $this->lastName, $this->affiliation);
    }

    /** @return string */
    function db_searchable_name() {
        return self::make_db_searchable_name($this->firstName, $this->lastName, $this->affiliation);
    }

    /** @return bool */
    function is_nea_nonascii() {
        return ($this->cflags & Contact::CF_NEANONASCII) !== 0;
    }

    /** @param 'firstName'|'lastName'|'affiliation' $key
     * @return string */
    function searchable_nea($key) {
        $s = $this->$key;
        if (($this->cflags & Contact::CF_NEANONASCII) !== 0) {
            $s = UnicodeHelper::deaccent($s);
        }
        return strtolower($s);
    }

    /** @return array{email?:string,given_name?:string,family_name?:string,affiliation?:string} */
    function unparse_nea_json() {
        return Author::unparse_nea_json_for($this);
    }

    /** @return array<string,1|2> */
    function completion_items() {
        $items = [];

        $x = strtolower(substr($this->email, 0, strpos($this->email, "@")));
        if ($x !== "") {
            $items[$x] = 2;
        }

        $sp = strpos($this->firstName, " ") ? : strlen($this->firstName);
        $x = strtolower(UnicodeHelper::deaccent(substr($this->firstName, 0, $sp)));
        if ($x !== "" && ctype_alnum($x)) {
            $items[$x] = 1;
        }

        $sp = strrpos($this->lastName, " ");
        $x = strtolower(UnicodeHelper::deaccent(substr($this->lastName, $sp ? $sp + 1 : 0)));
        if ($x !== "" && ctype_alnum($x)) {
            $items[$x] = 1;
        }

        return $items;
    }

    /** @param int $uid
     * @param Contact $u
     * @return ?ContactDecorations */
    private function _name_decorations($uid, $u) {
        if (array_key_exists($uid, $this->_name_decorations_map)) {
            return $this->_name_decorations_map[$uid];
        }

        if (!$this->can_view_user_tags()) {
            // NB also allows viewing PC and unlisted PC
            if ($u->contactXid === $this->contactXid) {
                return new ContactDecorations("my-mention", null, "");
            }
            return null;
        }

        $fl = $this->_name_decorations_flags;
        if ($fl === null) {
            $dt = $this->conf->tags();
            $test = ($dt->has_role_decoration ? " pc#0 listedpc#0 unlistedpc#0 bot#0" : "") . " dim#0";
            $test = $dt->censor(TagMap::CENSOR_VIEW, $test, $this, null);
            $this->_name_decorations_flags = $fl =
                ($test !== "" && $test !== " dim#0" ? self::CTFLAG_ROLES : 0)
                | (str_contains($test, "dim") ? self::CTFLAG_DISABLED : 0);
        }
        if (($fl & self::CTFLAG_ROLES) !== 0
            && ($u->roles & self::ROLE_ANYPC) === 0
            && ($u->cflags & self::CF_BOT) === 0) {
            $fl &= ~self::CTFLAG_ROLES;
        }
        if (($fl & self::CTFLAG_DISABLED) !== 0
            && $u->disabled_flags() === 0) {
            $fl &= ~self::CTFLAG_DISABLED;
        }
        if ($u->contactTags === null
            && $uid !== $this->contactId
            && $fl === 0) {
            return null;
        }

        $dt = $this->conf->tags();
        $aut = $u->viewable_tags($this, $fl & self::CTFLAG_ROLES);
        $cc_rn = $aut !== "" ? $dt->color_classes($aut) : "";
        if ($fl & self::CTFLAG_DISABLED) {
            $cc_ra = $cc_rn !== "" ? "{$cc_rn} tag-dim" : "tag-dim";
        } else {
            $cc_ra = $cc_rn;
        }
        $c_rn = $cc_rn !== "" ? "{$cc_rn} taghh" : "";
        $c_ra = $cc_ra !== "" ? "{$cc_ra} taghh" : "";
        if ($uid === $this->contactId) {
            $c_rn = $c_rn !== "" ? "{$c_rn} my-mention" : "my-mention";
            $c_ra = $c_ra !== "" ? "{$c_ra} my-mention" : "my-mention";
        }
        if ($aut !== "" && $dt->has(TagInfo::TFM_DECORATION)) {
            $decor = (new Tagger($this))->unparse_decoration_html($aut, Tagger::DECOR_USER);
        } else {
            $decor = "";
        }

        if ($c_rn !== "" || $c_ra !== "" || $decor !== "") {
            $nd = new ContactDecorations($c_rn, $c_rn === $c_ra ? null : $c_ra, $decor);
        } else {
            $nd = null;
        }
        $this->_name_decorations_map[$uid] = $nd;
        return $nd;
    }

    /** @param 'n'|'t'|'r'|'ra'|'rn'|'rx' $type
     * @param ReviewInfo|Contact|int $x
     * @param int $flags
     * @return mixed */
    function name_for($type, $x, $flags = 0) {
        $uid = is_int($x) ? $x : $x->contactId;
        if ($uid === $this->contactId) {
            $u = $this;
        } else if (is_int($x)) {
            $u = $this->conf->user_by_id($uid, USER_SLICE);
        } else if ($x instanceof ReviewInfo) {
            $u = $x->reviewer();
            if ($type === "r" && $x->name_ambiguous_for($this)) {
                $flags |= NAME_E;
            }
        } else {
            $u = $x;
        }

        if (!$u) {
            return "";
        }

        $flags |= NAME_P;
        if (($u->nameAmbiguous ?? false) || $type === "ra") {
            $flags |= NAME_E;
        }

        $n = Text::nameo($u, $flags);
        if ($type !== "t") {
            $n = htmlspecialchars($n);
        }

        if ($type[0] === "r"
            && ($this->isPC || $this->tracker_kiosk_state > 0)
            && ($nd = $this->_name_decorations($uid, $u))) {
            $k = $type === "rn" ? $nd->rn_classes : $nd->ra_classes ?? $nd->rn_classes;
            $n = ($k !== "" ? "<span class=\"{$k}\">{$n}</span>" : $n) . $nd->decorations;
        }

        if ($type === "rx") {
            $t = $uid === $this->contactId ? "This is you" : htmlspecialchars($u->email);
            $n = "<span class=\"taghl\" title=\"{$t}\">{$n}</span>";
        }

        // Marked wherever the name appears, for everyone who sees it: this is
        // the whole point of the account kind, and it is not conditioned on
        // roles, tags, or `can_view_user_tags` the way decorations are.
        if ($u->is_bot()) {
            $n .= $type === "t" ? self::bot_mark_text() : self::bot_mark_html();
        }

        return $n;
    }

    /** How a bot account is marked wherever its name appears. “AI” rather than
     * “bot”: this is what an author reads under a review, and to them “bot” is
     * jargon at best.
     * @return string */
    static function bot_mark_html() {
        return ' <span class="pcrole need-tooltip" data-tooltip="Written by an AI agent">AI</span>';
    }

    /** @return string */
    static function bot_mark_text() {
        return " (AI)";
    }

    /** @param int|Contact|ReviewInfo $x
     * @return string */
    function name_html_for($x) {
        return $this->name_for("n", $x);
    }

    /** @param int|Contact|ReviewInfo $x
     * @return string */
    function name_text_for($x) {
        return $this->name_for("t", $x);
    }

    /** @param int|Contact|ReviewInfo $x
     * @return string */
    function reviewer_html_for($x) {
        return $this->name_for($this->isPC ? "r" : "n", $x);
    }

    /** @param int|Contact|ReviewInfo $x
     * @return string */
    function reviewer_extended_html_for($x) {
        return $this->name_for($this->isPC ? "rx" : "n", $x);
    }

    /** @param int|Contact|ReviewInfo $x
     * @return string */
    function reviewer_text_for($x) {
        return $this->name_for("t", $x);
    }

    /** @param array<int,mixed> &$array */
    function ksort_cid_array(&$array) {
        $this->conf->prefetch_users_by_id(array_keys($array));
        uksort($array, function ($a, $b) {
            $au = $this->conf->user_by_id($a, USER_SLICE);
            $bu = $this->conf->user_by_id($b, USER_SLICE);
            if ($au && $au->pc_index !== null && $bu && $bu->pc_index !== null) {
                return $au->pc_index <=> $bu->pc_index;
            } else if ($au && $bu) {
                return call_user_func($this->conf->user_comparator(), $au, $bu);
            } else if ($au || $bu) {
                return $au ? -1 : 1;
            } else {
                return $a <=> $b;
            }
        });
    }

    /** @return bool */
    function has_email() {
        return !!$this->email;
    }

    /** @param string $email
     * @return bool */
    static function is_anonymous_email($email) {
        // see also PaperSearch, Mailer
        return substr_compare($email, "anonymous", 0, 9, true) === 0
            && (strlen($email) === 9 || ctype_digit(substr($email, 9)));
    }

    /** @param string $email
     * @return bool */
    static function is_example_email($email) {
        return validate_email($email)
            && preg_match('/[@.](test|example(?:|\.com|\.net|\.org|\.edu)|_\.[^@]+)\z/i' , $email);
    }

    /** Domain reserved for bot accounts. `.invalid` is reserved by RFC 2606, so
     * `is_plausible_email` already rejects it, which is why a bot is unmailable
     * and invisible to the contact database by address as well as by flag.
     * @var string */
    const BOT_EMAIL_DOMAIN = "bot.invalid";

    /** @param string $email
     * @return bool */
    static function is_bot_email($email) {
        $botlen = strlen(self::BOT_EMAIL_DOMAIN);
        $pos = strlen($email) - $botlen;
        return $pos > 1
            && substr_compare($email, self::BOT_EMAIL_DOMAIN, $pos, $botlen, true) === 0
            && ($email[$pos - 1] === "@" || $email[$pos - 1] === ".");
    }

    /** @param string $email
     * @return bool */
    static function cdb_allows_email($email) {
        return self::is_plausible_email($email);
    }

    /** Is this email plausibly reachable?
     * Disallows known example domains.
     * @param string $email
     * @return bool */
    static function is_plausible_email($email) {
        return validate_email($email)
            && !preg_match('/[@.](?:invalid|test|tld|example(?:|\.com|\.net|\.org|\.edu)|.|_\.[^@]+)\z/i', $email);
    }

    /** Is this email acceptable in an author list?
     * Allows example domains, but not `invalid` domains--except for bots,
     * when $allow_bots is set.
     * @param string $email
     * @param bool $allow_bots
     * @return bool */
    static function is_plausible_author_email($email, $allow_bots) {
        return validate_email($email)
            && (!preg_match('/[@.](?:invalid|.)\z/i', $email)
                || ($allow_bots && self::is_bot_email($email)));
    }

    /** @param string $email
     * @return bool
     * @deprecated */
    static function is_real_email($email) {
        return self::is_plausible_email($email);
    }

    /** @return bool */
    function is_anonymous_user() {
        return $this->email && self::is_anonymous_email($this->email);
    }

    /** @return bool */
    function is_signed_in() {
        // Meant to include users who have provided a password and users
        // who have signed in using a review token (this second class will
        // not have a contactId).
        return $this->email && $this->_activated !== 0;
    }

    /** @return bool */
    function has_account_here() {
        return $this->contactId > 0;
    }

    /** @return bool */
    function is_root_user() {
        return $this->_root_user;
    }

    /** @return bool
     * @deprecated */
    function is_admin_force() {
        return ($this->_overrides & self::OVERRIDE_CONFLICT) !== 0;
    }

    /** @return bool */
    function is_override_conflict() {
        return ($this->_overrides & self::OVERRIDE_CONFLICT) !== 0;
    }

    /** Is this user a PC member, listed or unlisted?
     * @return bool */
    function is_pc_member() {
        return ($this->roles & self::ROLE_ANYPC) !== 0;
    }

    /** Is this user a PC member who appears on the PC roster? Only code that
     * renders that roster should ask; everything else wants `is_pc_member`.
     * @return bool */
    function is_listed_pc_member() {
        return ($this->roles & self::ROLE_PC) !== 0;
    }

    /** @return bool */
    function is_pclike() {
        return ($this->roles & self::ROLE_PCLIKE) !== 0;
    }

    /** @return bool */
    function is_chairlike() {
        return ($this->roles & (self::ROLE_ADMIN | self::ROLE_CHAIR)) !== 0;
    }

    /** @return int
     * @deprecated */
    function viewable_pc_roles(Contact $viewer) {
        return $this->roles & $viewer->viewable_roles_mask();
    }

    /** @param int $roles
     * @return string */
    static function role_html_for($roles) {
        if (($roles & Contact::ROLE_PCLIKE) === 0) {
            return "";
        } else if (($roles & Contact::ROLE_CHAIR) !== 0) {
            $r = "chair";
        } else if (($roles & Contact::ROLE_ANYPC) !== 0) {
            $r = ($roles & Contact::ROLE_PC) !== 0 ? "PC" : "unlisted PC";
            if (($roles & Contact::ROLE_ADMIN) !== 0) {
                $r .= ", sysadmin";
            }
        } else {
            $r = "sysadmin";
        }
        return "<span class=\"pcrole\">{$r}</span>";
    }

    /** @param string $t
     * @return bool */
    function has_tag($t) {
        $len = strlen($t);
        if ($len === 2 && strcasecmp($t, "pc") === 0) {
            return ($this->roles & self::ROLE_ANYPC) !== 0;
        } else if ($len === 8 && strcasecmp($t, "listedpc") === 0) {
            return ($this->roles & self::ROLE_PC) !== 0;
        } else if ($len === 10 && strcasecmp($t, "unlistedpc") === 0) {
            return ($this->roles & self::ROLE_UNLISTEDPC) !== 0;
        } else if ($len === 3 && strcasecmp($t, "bot") === 0) {
            return ($this->cflags & self::CF_BOT) !== 0;
        }
        if ($this->contactTags === false) {
            trigger_error("Contact {$this->email} contactTags missing\n" . debug_string_backtrace());
            $this->contactTags = null;
        }
        return $this->contactTags
            && stripos($this->contactTags, " {$t}#") !== false;
    }

    /** @param string $t
     * @return ?float */
    function tag_value($t) {
        $len = strlen($t);
        if ($len === 2 && strcasecmp($t, "pc") === 0) {
            return ($this->roles & self::ROLE_ANYPC) !== 0 ? 0.0 : null;
        } else if ($len === 8 && strcasecmp($t, "listedpc") === 0) {
            return ($this->roles & self::ROLE_PC) !== 0 ? 0.0 : null;
        } else if ($len === 10 && strcasecmp($t, "unlistedpc") === 0) {
            return ($this->roles & self::ROLE_UNLISTEDPC) !== 0 ? 0.0 : null;
        } else if ($len === 3 && strcasecmp($t, "bot") === 0) {
            return ($this->cflags & self::CF_BOT) !== 0 ? 0.0 : null;
        } else if ($this->contactTags
                   && ($p = stripos($this->contactTags, " {$t}#")) !== false) {
            return (float) substr($this->contactTags, $p + $len + 2);
        }
        return null;
    }

    const CTFLAG_ROLES = 1;
    const CTFLAG_DISABLED = 2;

    /** @param Contact|Author $x
     * @param 0|1|2|3 $ctflags
     * @return string */
    static function all_user_tags_for($x, $ctflags) {
        // See also _name_decorations, which depends on the tags used for roles
        // and disablement
        $tags = "";
        if (($ctflags & self::CTFLAG_ROLES) !== 0) {
            if (($x->roles & self::ROLE_ANYPC) !== 0) {
                $rtag = ($x->roles & self::ROLE_PC) !== 0 ? "listedpc" : "unlistedpc";
                $tags = " pc#0 {$rtag}#0";
            }
            if (($x->cflags & self::CF_BOT) !== 0) {
                $tags .= " bot#0";
            }
        }
        if (($x->contactTags ?? "") !== "") {
            $tags .= $x->contactTags;
        }
        if (($ctflags & self::CTFLAG_DISABLED) !== 0
            && $x->disabled_flags() !== 0) {
            $tags .= " dim#0";
        }
        return $tags;
    }

    /** @return string
     * @deprecated */
    function all_user_tags() {
        return self::all_user_tags_for($this, self::CTFLAG_ROLES);
    }

    /** @return string
     * @param 0|1|2|3 $ctflags */
    function viewable_tags(Contact $viewer, $ctflags = self::CTFLAG_ROLES) {
        // see also Contact::calculate_name_for
        if ($viewer->can_view_user_tags()
            || $viewer->contactXid === $this->contactXid) {
            $tags = self::all_user_tags_for($this, $ctflags);
            return $this->conf->tags()->censor(TagMap::CENSOR_VIEW, $tags, $viewer, null);
        }
        return "";
    }

    /** @return string */
    function viewable_color_classes(Contact $viewer) {
        if (($tags = $this->viewable_tags($viewer))) {
            return $this->conf->tags()->color_classes($tags);
        }
        return "";
    }

    /** @param string $perm
     * @return bool */
    function has_permission($perm) {
        // other code assumes `has_permission(null)` is always true
        // XXX Should negative permissions ever apply to non-PC users?
        if (!$perm) {
            return true;
        }
        $ch = $perm[0];
        if ($ch === "+") {
            return $this->has_tag(substr($perm, 1));
        } else if ($ch === "-") {
            return $this->isPC && !$this->has_tag(substr($perm, 1));
        }
        return (string) $this->contactXid === $perm;
    }

    /** @param string $xright
     * @return bool */
    function check_xtrack($xright) {
        return $this->isPC
            && (($p = $this->conf->xtrack_permission($xright))
                ? $this->has_permission($p)
                : !str_ends_with($xright, "!"));
    }


    /** @return object */
    private function make_data() {
        $this->_slice !== 0 && $this->unslice();
        if ($this->_jdata === null) {
            if (is_string($this->data)) {
                $x = json_decode($this->data);
            } else if (is_array($this->data)) {
                $x = array_to_object_recursive($this->data);
            } else {
                $x = null;
            }
            $this->_jdata = is_object($x) ? $x : (object) [];
        }
        return $this->_jdata;
    }

    /** @param ?string $key */
    function data($key = null) {
        $d = $this->make_data();
        if ($key) {
            return $d->$key ?? null;
        }
        return $d;
    }

    /** @return 'light'|'dark'|null */
    function theme() {
        $t = $this->data("theme");
        return $t === "light" || $t === "dark" ? $t : null;
    }

    /** @return ?string */
    function session_theme(Qrequest $qreq) {
        if (($themes = $qreq->gsession("themes"))
            && is_array($themes)
            && ($ui = $this->base_user()->session_index()) >= 0
            && $ui < count($themes)
            && ($themes[$ui] === null || is_string($themes[$ui]))) {
            return $themes[$ui];
        }
        return null;
    }

    /** @param string $key
     * @return bool */
    function set_data_prop($key, $value) {
        $d = $this->make_data();
        if (($d->$key ?? null) === $value) {
            return false;
        }
        $this->_mod_undo = $this->_mod_undo ?? [];
        if (!array_key_exists("data", $this->_mod_undo)) {
            $this->_mod_undo["data"] = $this->data;
        }
        if ($value !== null) {
            $d->$key = $value;
        } else {
            unset($d->$key);
        }
        return true;
    }

    /** @param string $key
     * @deprecated */
    function set_data($key, $value) {
        $this->set_data_prop($key, $value);
    }

    function clear_data_prop() {
        $this->_slice !== 0 && $this->unslice();
        if ($this->_jdata !== null || $this->data !== null) {
            $this->_mod_undo = $this->_mod_undo ?? [];
            if (!array_key_exists("data", $this->_mod_undo)) {
                $this->_mod_undo["data"] = $this->data;
            }
            $this->data = $this->_jdata = null;
        }
    }

    /** @return ?string */
    private function encode_data() {
        $t = json_encode_db($this->make_data());
        return $t !== "{}" ? $t : null;
    }

    /** @param string $key
     * @param mixed $value */
    function save_data($key, $value) {
        $this->merge_and_save_data((object) [$key => array_to_object_recursive($value)]);
    }

    /** @param object|array $data */
    function merge_and_save_data($data) {
        $change = array_to_object_recursive($data);
        $this->modify_data(function ($u) use ($change) {
            object_replace_recursive($u->make_data(), $change);
        });
    }

    /** @param callable(Contact) $f */
    function modify_data($f) {
        $cdb = $this->cdb_confid !== 0;
        $key = $cdb ? "contactDbId" : "contactId";
        $uid = $cdb ? $this->contactDbId : $this->contactId;
        assert($uid > 0);
        Dbl::compare_exchange(
            $this->dblink(),
            "select `data` from ContactInfo where {$key}=?", [$uid],
            function ($old) use ($f) {
                $this->data = $old;
                $this->_jdata = null;
                $f($this);
                return $this->encode_data();
            },
            "update ContactInfo set data=?{desired} where {$key}=? and data?{expected}e", [$uid]
        );
    }

    /** @return ?string */
    function data_str() {
        $this->_slice !== 0 && $this->unslice();
        if ($this->_jdata === null
            && ($this->data === null || is_string($this->data))) {
            return $this->data === "{}" ? null : $this->data;
        }
        return $this->encode_data();
    }


    /** @return bool */
    function has_capability() {
        return $this->_capabilities !== null || $this->_review_tokens !== null;
    }

    /** @param string $name
     * @return mixed */
    function capability($name) {
        return $this->_capabilities[$name] ?? null;
    }

    /** @param string $name
     * @param mixed $value
     * @return bool */
    function set_capability($name, $value) {
        $oldval = $this->capability($name);
        if (($value ? : null) === $oldval) {
            return false;
        }
        if ($value) {
            $this->_capabilities[$name] = $value;
        } else {
            unset($this->_capabilities[$name]);
            if (empty($this->_capabilities)) {
                $this->_capabilities = null;
            }
        }
        $this->update_my_rights();
        return true;
    }

    /** @param string $text */
    function apply_capability_text($text) {
        // Add capabilities from arguments; program defensively
        $words = preg_split('/ ++/', substr($text, 0, 4096), 33, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $i => $s) {
            if ($i < 32 && ($uf = $this->conf->token_handler($s))) {
                call_user_func($uf->apply_function, $this, $uf, $s);
            }
        }
    }

    function clear_capabilities() {
        $this->_capabilities = null;
        unset($this->_hoturl_defaults["cap"]);
        $this->update_my_rights();
    }

    /** @param int $pid
     * @return bool */
    function has_capability_for($pid) {
        return $this->_capabilities !== null
            && (isset($this->_capabilities["@av{$pid}"])
                || isset($this->_capabilities["@ra{$pid}"]));
    }

    /** @return list<int> */
    private function capability_paper_ids($pfx) {
        $pids = [];
        foreach ($this->_capabilities ?? [] as $k => $v) {
            if (str_starts_with($k, $pfx)
                && ($p = stoi(substr($k, strlen($pfx)))) !== null)
                $pids[] = $p;
        }
        return $pids;
    }

    /** @return list<int> */
    function author_view_capability_paper_ids() {
        return $this->_capabilities ? $this->capability_paper_ids("@av") : [];
    }

    /** @param int|PaperInfo $p
     * @return ?int */
    function reviewer_capability($p) {
        $pid = is_int($p) ? $p : $p->paperId;
        return $this->_capabilities["@ra{$pid}"] ?? null;
    }

    /** @param int|PaperInfo $p
     * @return ?Contact */
    function reviewer_capability_user($p) {
        $pid = is_int($p) ? $p : $p->paperId;
        if (($rcid = $this->_capabilities["@ra{$pid}"] ?? null)
            && ($u = $this->conf->user_by_id($rcid, USER_SLICE))
            && !$u->is_disabled()) {
            return $u;
        }
        return null;
    }

    /** @return list<int> */
    function reviewer_capability_paper_ids() {
        return $this->_capabilities ? $this->capability_paper_ids("@ra") : [];
    }


    /** @return array<string,string> */
    function hoturl_defaults() {
        return $this->_hoturl_defaults ?? [];
    }

    /** @param string $text
     * @param bool $add */
    function set_default_cap_param($text, $add) {
        $cap = $this->_hoturl_defaults["cap"] ?? "";
        $a = array_diff(explode(" ", $cap), [$text, ""]);
        if ($add) {
            $a[] = $text;
        }
        if (empty($a)) {
            unset($this->_hoturl_defaults["cap"]);
        } else {
            $this->_hoturl_defaults["cap"] = join(" ", $a);
        }
    }


    /** @param ?Qrequest $qreq */
    function escape($qreq = null) {
        $qreq = $qreq ?? Qrequest::$main_request;

        if (friendly_boolean($qreq->ajax)) {
            if ($this->is_empty()) {
                $m = "<0>You have been signed out";
            } else if (!$this->is_signed_in()) {
                $m = "<0>You must sign in to access this function";
            } else {
                $m = "<0>You don’t have permission to access this function";
            }
            $jr = JsonResult::make_error($this->is_signed_in() ? 403 : 401, $m);
            if (!$this->is_signed_in()) {
                $jr->set("signedout", true);
                $jr->set("loggedout", true); // XXX backward compat
            }
            json_exit($jr);
        }

        if ($this->is_signed_in()) {
            Multiconference::fail($qreq, 403, ["link" => true], "<0>Page inaccessible");
        }

        $x = [];
        if (($path = $qreq->path())) {
            $x["__PATH__"] = preg_replace('/^\/+/', "", $path);
        }
        $url = $this->conf->selfurl($qreq, $x, Conf::HOTURL_SITEREL);

        if (!$qreq->valid_post()) {
            Multiconference::fail($qreq, 401, new FailureReason($this->conf, [
                "signin" => $qreq->page(),
                "signinUrl" => $this->conf->hoturl("signin", ["redirect" => $url])
            ]));
        }

        // Preserve post values across session expiration.
        $qreq->open_session();
        $qreq->set_gsession("login_bounce", [$this->conf->session_key, $url, $qreq->page(), $_POST, Conf::$now + 120]);
        $this->conf->feedback_msg([
            MessageItem::error($this->conf->_i("signin_required", new FmtArg("action", $qreq->page()))),
            MessageItem::inform("<0>Your changes were not saved. After signing in, you may try to submit them again")
        ]);
        $qreq->redirect(null);
    }


    const SAVE_ANY_EMAIL = 1;
    const SAVE_SELF_REGISTER = 2;

    /** @param string $prop
     * @param int $shape */
    private function prop1($prop, $shape) {
        if ($this->_slice !== 0 && ($shape & self::PROP_SLICE) === 0) {
            $this->unslice();
        }
        return ($shape & self::PROP_DATA) === 0 ? $this->$prop : $this->data($prop);
    }

    /** @param string $prop
     * @param mixed $value
     * @return mixed */
    private function clean_prop_value($prop, $value) {
        if ($prop === "roles") {
            return $value & ($this->cdb_confid === 0 ? self::ROLE_DBMASK : self::ROLE_CDBMASK);
        } else if ($prop === "cflags") {
            return $value > 0 ? $value & self::CFM_DB : $value;
        }
        assert(false);
        return $value;
    }

    /** @param string $prop
     * @param mixed $value
     * @return bool */
    private function prop_value_overflows($prop, $value) {
        return $prop === "collaborators"
            && is_string($value)
            && strlen($value) >= 8190;
    }

    /** @param string $prop */
    function prop($prop) {
        $shape = self::$props[$prop] ?? 0;
        if ($shape === 0) {
            throw new Exception("bad prop {$prop}");
        }
        return $this->prop1($prop, $shape);
    }

    /** @param string $prop */
    function gprop($prop) {
        $shape = self::$props[$prop] ?? 0;
        if ($shape === 0) {
            throw new Exception("bad prop {$prop}");
        }
        $value = $this->prop1($prop, $shape);
        if ($value === null || ($value === "" && ($shape & self::PROP_NULL) !== 0)) {
            if (($shape & self::PROP_CDB) !== 0
                && ($cdbu = $this->cdb_user())
                && $cdbu !== $this
                && (($shape & self::PROP_NAME) === 0
                    || ($this->firstName === "" && $this->lastName === ""))) {
                $value = $cdbu->prop1($prop, $shape);
            }
        }
        return $value;
    }

    /** @param string $prop
     * @param mixed $value
     * @param 0|1|2 $ifempty
     * @return void
     *
     * `$ifempty` is used to control whether updates are ignored. This
     * important when merging users from different sources.
     * 0: allow all updates
     * 1: allow if current value is empty or (new value is nonempty and user
     *    is placeholder)
     * 2: allow if current value is empty */
    function set_prop($prop, $value, $ifempty = 0) {
        // validate argument
        $shape = self::$props[$prop] ?? 0;
        if ($shape === 0) {
            throw new Exception("bad prop {$prop}");
        }
        if (($value !== null || ($shape & self::PROP_NULL) === 0)
            && ((($shape & self::PROP_INT) !== 0 && !is_int($value))
                || (($shape & self::PROP_BOOL) !== 0 && !is_bool($value))
                || (($shape & self::PROP_STRING) !== 0 && !is_string($value))
                || (($shape & self::PROP_STRINGLIST) !== 0 && !is_string_list($value)))) {
            throw new Exception("bad prop type {$prop} " . var_export($value, true));
        }
        // check if property applies here
        if (($shape & ($this->cdb_confid !== 0 ? self::PROP_CDB : self::PROP_LOCAL)) === 0) {
            return;
        }
        // check `$ifempty`
        $old = $this->prop1($prop, $shape);
        if ($ifempty !== 0
            && ($ifempty === 2
                || ($this->cflags & self::CF_PLACEHOLDER) === 0
                || $value === null
                || $value === "")
            && $old !== null
            && $old !== "") {
            return;
        }
        // simplify
        if (($shape & self::PROP_SIMPLIFY) !== 0 && is_string($value)) {
            $value = simplify_whitespace($value);
        }
        if ($value === "" && ($shape & self::PROP_NULL) !== 0) {
            $value = null;
        }
        if ($prop === "roles") {
            $value = self::normalize_roles($value);
        }
        // save
        $this->_mod_undo = $this->_mod_undo ?? [];
        if (($shape & self::PROP_DATA) !== 0) {
            if (!$this->set_data_prop($prop, $value)) {
                $shape &= ~self::PROP_UPDATE;
            }
        } else {
            $has_old = array_key_exists($prop, $this->_mod_undo);
            $oldv = $has_old ? $this->_mod_undo[$prop] : $old;
            $newv = $value;
            if (($shape & self::PROP_SPECIAL) !== 0) {
                $oldv = $this->clean_prop_value($prop, $oldv);
                $newv = $this->clean_prop_value($prop, $newv);
            }
            if ($oldv !== $newv
                || ($newv === null
                    && ($this->cdb_confid !== 0 ? $this->contactDbId <= 0 : $this->contactId <= 0))) {
                if (!$has_old) {
                    $this->_mod_undo[$prop] = $old;
                }
            } else {
                if ($has_old) {
                    unset($this->_mod_undo[$prop]);
                }
                $shape &= ~self::PROP_UPDATE;
            }
            $this->$prop = $value;
        }
        if (($shape & self::PROP_UPDATE) !== 0) {
            if (!array_key_exists("updateTime", $this->_mod_undo)) {
                $this->_mod_undo["updateTime"] = $this->updateTime;
            }
            $this->updateTime = Conf::$now;
        }
        if ($prop === "roles" || $prop === "cflags") {
            $this->set_roles_properties();
        } else if ($prop === "email") {
            $this->_aucollab_matchers = $this->_aucollab_general_pregexes = null;
        } else if ($prop === "firstName" || $prop === "lastName" || $prop === "affiliation") {
            $this->_aucollab_matchers = $this->_aucollab_general_pregexes = null;
            $nonascii = is_usascii($this->firstName . $this->lastName . $this->affiliation)
                ? 0 : self::CF_NEANONASCII;
            if (($this->cflags & self::CF_NEANONASCII) !== $nonascii) {
                $this->set_prop("cflags", ($this->cflags & ~self::CF_NEANONASCII) | $nonascii);
            }
        }
    }

    /** @param string $tag
     * @param false|int|float $value
     * @param bool $ifunset
     * @return void */
    function change_tag_prop($tag, $value, $ifunset = false) {
        assert(!preg_match('/\A(?:any|all|none|enabled|disabled|pc|chair|admin|sysadmin)\z/i', $tag));
        $shape = self::$props["contactTags"];
        $svalue = $this->prop1("contactTags", $shape) ?? "";
        if (($pos = stripos($svalue, " {$tag}#")) !== false) {
            if ($ifunset) {
                return;
            }
            $epos = $pos + strlen($tag) + 2;
            $space = strpos($svalue, " ", $epos);
            $space = $space === false ? strlen($svalue) : $space;
            if ($value !== false) {
                $svalue = substr($svalue, 0, $epos) . ((float) $value) . substr($svalue, $space);
            } else {
                $svalue = substr($svalue, 0, $pos) . substr($svalue, $space);
            }
        } else if ($value !== false) {
            $lvalue = $svalue === "" ? [] : explode(" ", trim($svalue));
            $lvalue[] = "{$tag}#" . ((float) $value);
            sort($lvalue);
            $svalue = " " . join(" ", $lvalue);
        }
        $this->set_prop("contactTags", $svalue === "" ? null : $svalue);
    }

    /** @param ?string $prop
     * @return bool */
    function prop_changed($prop = null) {
        if (!$prop) {
            return !empty($this->_mod_undo);
        } else if (((self::$props[$prop] ?? 0) & self::PROP_DATA) === 0) {
            return array_key_exists($prop, $this->_mod_undo ?? []);
        } else if (!array_key_exists("data", $this->_mod_undo ?? [])) {
            return false;
        }
        $old_data = json_decode($this->_mod_undo["data"] ?? "{}") ?? (object) [];
        return $this->data($prop) !== ($old_data->$prop ?? null);
    }

    /** @return bool */
    function save_prop() {
        if ($this->cdb_confid !== 0) {
            $idk = "contactDbId";
            $flag = self::PROP_CDB;
        } else {
            $idk = "contactId";
            $flag = self::PROP_LOCAL;
        }
        if (empty($this->_mod_undo) && $this->$idk > 0) {
            return true;
        }
        $this->_mod_undo = $this->_mod_undo ?? [];
        if ($this->$idk <= 0) {
            if (!array_key_exists("password", $this->_mod_undo)) {
                $this->password = validate_email($this->email) ? " unset" : " nologin";
                $this->passwordTime = Conf::$now;
            }
            if ($flag === self::PROP_LOCAL
                && !array_key_exists("cdbRoles", $this->_mod_undo)) {
                $this->cdbRoles = 0;
            }
            if (!array_key_exists("primaryContactId", $this->_mod_undo)) {
                $this->primaryContactId = 0;
            }
        }
        $qf = $qv = [];
        foreach (self::$props as $prop => $shape) {
            if (($shape & $flag) === 0
                || ($shape & self::PROP_DATA) !== 0
                || (!array_key_exists($prop, $this->_mod_undo)
                    && ($this->$idk > 0 || ($shape & self::PROP_NULL) !== 0))) {
                continue;
            }
            $value = $this->prop1($prop, $shape);
            if (($shape & self::PROP_SPECIAL) !== 0) {
                $value = $this->clean_prop_value($prop, $value);
            }
            if ($value === false || $value === true) {
                $value = (int) $value;
            } else if ($value === null && ($shape & self::PROP_NULL) === 0) {
                $value = 0;
            } else if ($value !== null
                       && ($max_length = self::$prop_max_length[$prop] ?? null) !== null
                       && strlen($value) > $max_length) {
                $value = $this->$prop = UnicodeHelper::utf8_truncate($value, $max_length);
            }
            if (($shape & self::PROP_OVERFLOWABLE) !== 0) {
                $overflow = $this->prop_value_overflows($prop, $value);
                $qf[] = "{$prop}=?";
                $qv[] = $overflow ? null : $value;
                $qf[] = "{$prop}Overflow=?";
                $qv[] = $overflow ? $value : null;
            } else if ($prop === "roles" && $this->$idk > 0) {
                $qf[] = "{$prop}=({$prop}&~?)|?";
                '@phan-var-force int $value';
                $old_value = $this->_mod_undo[$prop] ?? 0;
                $qv[] = ($old_value & ~$value) | self::roles_displaced_by($value);
                $qv[] = ~$old_value & $value;
            } else {
                $qf[] = "{$prop}=?";
                $qv[] = $value;
            }
        }
        if (array_key_exists("data", $this->_mod_undo)) {
            $qf[] = "`data`=?";
            $qv[] = $this->data = $this->encode_data();
        }
        if ((array_key_exists("firstName", $this->_mod_undo)
             || array_key_exists("lastName", $this->_mod_undo)
             || array_key_exists("affiliation", $this->_mod_undo))
            && $this->cdb_confid === 0) {
            $qf[] = "unaccentedName=?";
            $qv[] = $this->db_searchable_name();
        }
        if ($this->$idk > 0) {
            $qv[] = $this->$idk;
            $result = Dbl::qe_apply($this->dblink(), "update ContactInfo set " . join(", ", $qf) . " where {$idk}=?", $qv);
        } else {
            assert($this->email !== "");
            $result = Dbl::qe_apply($this->dblink(), "insert into ContactInfo set " . join(", ", $qf) . " on duplicate key update cflags=cflags", $qv);
            if ($result->affected_rows > 0) {
                $this->$idk = (int) $result->insert_id;
                if ($this->cdb_confid === 0) {
                    $this->contactXid = (int) $result->insert_id;
                }
            }
        }
        // check for errors
        if ($result->is_error()) {
            error_log("{$this->conf->dbname}: save {$this->email} fails {$result->errno} " . debug_string_backtrace());
            return false;
        } else if ($this->$idk <= 0) {
            return false;
        }
        // otherwise, success
        // enqueue CDB update if necessary
        if ($this->cdb_confid !== 0
            && array_key_exists("updateTime", $this->_mod_undo)) {
            $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_PROFILE);
        }
        if ($this->cdb_confid === 0
            && array_key_exists("roles", $this->_mod_undo)) {
            $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_ROLES);
            $this->conf->invalidate_caches("pc");
        }
        if ($this->cdb_confid === 0
            && array_key_exists("cflags", $this->_mod_undo)) {
            $cf0 = $this->_mod_undo["cflags"];
            $cf1 = $this->cflags;
            $dmask = self::CFM_DISABLEMENT & self::CFM_DB;
            if ((($cf0 & $dmask) !== 0) !== (($cf1 & $dmask) !== 0)
                && !array_key_exists("roles", $this->_mod_undo)) {
                $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_ROLES);
            }
            if (($cf0 & ~$cf1 & self::CF_PLACEHOLDER) !== 0) {
                $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_PLACEHOLDER);
            }
            if (($cf0 & ~$cf1 & self::CF_UNCONFIRMED) !== 0) {
                $this->conf->register_cdb_user_update($this, Conf::CDB_UPDATE_CONFIRMED);
            }
            if (($cf1 & self::CF_BOT) !== 0
                && (($cf0 ^ $cf1) & self::CF_DELETED) !== 0) {
                BotContact::register_bot_change($this);
            }
        }
        // invalidate user cache
        $this->_mod_undo = null;
        $this->conf->invalidate_user($this, true);
        return true;
    }

    function abort_prop() {
        foreach ($this->_mod_undo as $prop => $value) {
            $this->$prop = $value;
        }
        $this->commit_prop();
    }

    function commit_prop() {
        $this->_mod_undo = $this->_jdata = null;
        $this->_aucollab_matchers = $this->_aucollab_general_pregexes = null;
        $this->set_roles_properties();
    }

    /** @param bool $confirm
     * @param ?Contact $actor
     * @return bool */
    function activate_placeholder($confirm, $actor = null) {
        // see also PaperStatus::_execute_author_changes
        $mask = self::CF_PLACEHOLDER | ($confirm ? self::CF_UNCONFIRMED : 0);
        if (($this->cflags & $mask) === 0
            || ($this->cflags & self::CFM_DISABLEMENT & ~self::CF_PLACEHOLDER) !== 0) {
            return false;
        }
        $create = ($this->cflags & self::CF_PLACEHOLDER) !== 0;
        $this->set_prop("cflags", $this->cflags & ~$mask);
        $this->save_prop();
        if ($actor && $create) {
            $this->log_create($actor);
        }
        return true;
    }


    /** Return `$roles` with implied roles added and conflicting roles
     * removed: chair implies (listed) PC, and listed PC beats unlisted PC.
     * @param int $roles
     * @return int */
    static function normalize_roles($roles) {
        if (($roles & self::ROLE_CHAIR) !== 0) {
            $roles |= self::ROLE_PC;
        }
        if (($roles & self::ROLE_PC) !== 0) {
            $roles &= ~self::ROLE_UNLISTEDPC;
        }
        return $roles;
    }

    /** Return the roles that `$roles` excludes, which a relative update to
     * `$roles` should clear even if they were set concurrently.
     * @param int $roles
     * @return int */
    static function roles_displaced_by($roles) {
        return ($roles & self::ROLE_PC) !== 0 ? self::ROLE_UNLISTEDPC : 0;
    }

    /** @param int $new_roles
     * @param ?Contact $actor
     * @return int */
    function save_roles($new_roles, $actor) {
        if (($new_roles & self::ROLE_DBMASK) !== $new_roles) {
            $new_roles &= self::ROLE_DBMASK;
            error_log("bad \$new_roles {$new_roles}: " . debug_string_backtrace());
        }
        $new_roles = self::normalize_roles($new_roles);
        $old_roles = ($this->_mod_undo["roles"] ?? $this->roles) & self::ROLE_DBMASK;
        $remove_roles = $old_roles & ~$new_roles;
        $add_roles = ~$old_roles & $new_roles;
        $clear_roles = $remove_roles | self::roles_displaced_by($new_roles);
        if (($old_roles & (self::ROLE_ADMIN | self::ROLE_CHAIR)) !== 0
            && ($new_roles & (self::ROLE_ADMIN | self::ROLE_CHAIR)) === 0) {
            // ensure there's at least one chair or system administrator
            // (MySQL 5.5 requires this syntax, not a subselect)
            $result = $this->conf->qe("update ContactInfo c, (select contactId from ContactInfo where roles>? and (roles&?)!=0 and contactId!=? limit 1) d
                set c.roles=(c.roles&~?)|?
                where c.contactId=? and d.contactId is not null",
                self::ROLE_PC, self::ROLE_ADMIN | self::ROLE_CHAIR, $this->contactId,
                $clear_roles, $add_roles, $this->contactId);
            if ($result->affected_rows === 0) {
                return $old_roles;
            }
        } else {
            $result = $this->conf->qe("update ContactInfo set roles=(roles&~?)|? where contactId=?",
                $clear_roles, $add_roles, $this->contactId);
        }
        unset($this->_mod_undo["roles"]);
        // save the roles bits
        $this->roles = ($this->roles & ~self::ROLE_DBMASK) | $new_roles;
        $this->set_roles_properties();
        $this->conf->invalidate_user($this, true);
        $this->update_cdb_roles();
        if (($add_roles | $remove_roles) & self::ROLE_PCLIKE) {
            $this->conf->log_for($actor ?? $this, $this, "Account edited: roles [" . UserStatus::unparse_roles_diff($old_roles, $new_roles) . "]");
            $this->conf->invalidate_caches("pc");
        }
        return $new_roles;
    }

    private function importable_props() {
        $f = self::PROP_IMPORT | ($this->cdb_confid !== 0 ? self::PROP_CDB : self::PROP_LOCAL);
        foreach (self::$props as $prop => $shape) {
            if (($shape & $f) === $f)
                yield $prop => $shape;
        }
    }

    /** @param Contact $src
     * @param 0|1|2 $ifempty */
    function import_prop($src, $ifempty) {
        foreach ($this->importable_props() as $prop => $shape) {
            if (($value = $src->prop1($prop, $shape)) !== null
                && $value !== "") {
                $this->set_prop($prop, $value, $ifempty);
            }
        }

        // disablement import is special
        // source is disabled local user, creating cdb user: cdb is placeholder
        $sdflags = $src->cflags & self::CFM_DISABLEMENT;
        if ($sdflags !== 0
            && $this->cdb_confid !== 0
            && $this->contactDbId === 0) {
            $this->set_prop("cflags", ($this->cflags & ~self::CF_DELETED) | self::CF_PLACEHOLDER);
        }
        // source is non-placeholder local user: this is not placeholder
        if ($src->cdb_confid === 0
            && $sdflags === 0
            && ($this->cflags & self::CF_PLACEHOLDER) !== 0) {
            $this->set_prop("cflags", $this->cflags & ~self::CF_PLACEHOLDER);
        }
        // source is globally disabled/deleted cdb user:
        // this local user is disabled/deleted
        $sdflags_del = $sdflags & (self::CF_GDISABLED | self::CF_DELETED);
        if ($sdflags_del !== 0
            && $src->cdb_confid !== 0
            && $this->cdb_confid === 0) {
            $this->set_prop("cflags", $this->cflags | $sdflags_del);
        }

        // unconfirmed import is special
        // source is confirmed: this is confirmed, unless this is a local
        // user and `$Opt["contactdbConfirm"]` is false
        if (($src->cflags & self::CF_UNCONFIRMED) === 0
            && ($src->cdb_confid === 0
                || $this->cdb_confid !== 0
                || ($this->conf->opt("contactdbConfirm") ?? true))) {
            $this->set_prop("cflags", $this->cflags & ~self::CF_UNCONFIRMED);
        }
    }

    /** @param 0|1|2 $ifempty */
    function export_prop($ifempty) {
        if (($cdbu = $this->cdb_user())) {
            $cdbu->import_prop($this, $ifempty);
            $cdbu->save_prop();
        }
    }

    /** Return the local account with this email. The database collation can
     * match a different email (it ignores accents and control characters),
     * so check the result.
     * @return ?Contact */
    private function _fresh_local_user() {
        $u = $this->conf->fresh_user_by_email($this->email);
        return $u && strcasecmp($u->email, $this->email) === 0 ? $u : null;
    }

    /** @param int $flags
     * @param ?Contact $actor
     * @return ?Contact */
    function store($flags = 0, $actor = null) {
        // clean registration
        assert(is_string($this->email));
        assert($this->email === trim($this->email));
        assert($this->contactId <= 0);

        // maybe refuse to create
        $localu = null;
        $valid_email = validate_email($this->email);
        if ((($flags & self::SAVE_ANY_EMAIL) === 0
             && !validate_email($this->email))
            || (($flags & self::SAVE_SELF_REGISTER) !== 0
                && !$this->allow_self_register())) {
            $localu = $this->_fresh_local_user();
            if (!$localu) {
                return null;
            }
        }

        // `$this` will become a non-cdb user, so invalidate it
        if ($this->cdb_confid !== 0) {
            $this->unslice();
            $this->conf->invalidate_user($this);
            $this->cdb_confid = $this->contactDbId = 0;
            $this->_cdb_user = false;
            // a signed-in user (not actas, not token) confirms themselves
            if (!($this->conf->opt("contactdbConfirm") ?? true)
                && ($this->_activated & self::ACTIVATED_TYPE_MASK) !== self::ACTIVATED_YES) {
                $this->cflags |= self::CF_UNCONFIRMED;
            }
        }

        // look up cdb account
        $cdbu = null;
        if (self::cdb_allows_email($this->email)
            && !$this->is_bot() /* defense in depth */
            && ($cdb = $this->conf->contactdb())) {
            $cdbu = $this->cdb_user() ?? Contact::make_cdb_email($this->conf, $this->email);
        }

        // import properties from cdb
        if (!$localu) {
            $localu = $this->_store_create($cdbu, $actor);
            if (!$localu && $this->contactId <= 0) {
                // failed to create user
                return null;
            }
        }

        // if `$localu` is set, update local user
        if ($localu) {
            $localu->import_prop($this, $localu->is_placeholder() ? 0 : 1);
            $localu->save_prop(); // may do nothing
            $this->unslice_using($localu, true);
            $this->set_roles_properties();
        }

        // update cdb user if necessary
        if ($cdbu) {
            $cdbu->import_prop($this, $cdbu->is_placeholder() ? 0 : 1);
            $cdbu->save_prop();
        }

        return $this;
    }

    /** @param ?Contact $cdbu
     * @param ?Contact $actor
     * @return ?Contact */
    private function _store_create($cdbu, $actor) {
        $this->_mod_undo = ["cflags" => -1, "data" => null];
        foreach ($this->importable_props() as $prop => $shape) {
            if (($shape & self::PROP_DATA) === 0) {
                $this->_mod_undo[$prop] = ($shape & self::PROP_NULL) !== 0 ? null : "";
            }
        }

        if ($cdbu) {
            $this->password = "";
            if ($cdbu->contactDbId > 0) {
                $this->import_prop($cdbu, $cdbu->is_placeholder() ? 2 : 0);
                $this->passwordTime = $cdbu->passwordTime;
            } else {
                $this->passwordTime = 0;
            }
            $this->passwordUseTime = 0;
            $this->_mod_undo["password"] = null;
            $this->_mod_undo["passwordTime"] = null;
            $this->_mod_undo["passwordUseTime"] = null;
        }
        $this->_cdb_user = $cdbu;

        if (!$this->save_prop()) {
            // maybe user actually already existed; return it as `$localu`
            return $this->_fresh_local_user();
        }

        // log creation of non-placeholder accounts
        if (($this->cflags & self::CF_PLACEHOLDER) === 0) {
            $this->log_create($actor);
        }

        // mark creation of bot accounts
        if (($this->cflags & self::CF_BOT) !== 0) {
            BotContact::register_bot_change($this);
        }

        // if importing a secondary user, automatically import the primary
        if ($cdbu
            && $cdbu->primaryContactId > 0
            && ($cdbpri = $this->conf->cdb_user_by_id($cdbu->primaryContactId))) {
            (new ContactPrimary($this))->link($this, $cdbpri);
        }

        // we created the user, so no `$localu` (preexisting local user)
        return null;
    }

    /** @param ?Contact $actor */
    function log_create($actor) {
        $msg = "Account created";
        if (($this->cflags & self::CFM_DISABLEMENT & ~self::CF_ROLEDISABLED) !== 0) {
            $msg .= ", disabled";
        }
        $this->conf->log_for($actor && $actor->has_email() ? $actor : $this, $this, $msg);
    }


    // PASSWORDS
    //
    // Password values
    // * "": Unset password. In contactdb, means local password allowed.
    // * " unset": Affirmatively unset password. In contactdb, overrides older
    //   local passwords.
    // * " reset": Affirmatively reset password. User must reset password to
    //   log in.
    // * " nologin": Disallows login and cannot be reset.
    // * " $[password_hash]": Hashed password.
    // * "[not space]....": Legacy plaintext password, reset to hashed password
    //   on successful login.
    // * " [hashmethod] [keyid] [salt][hash_hmac]": Legacy hashed password
    //   using hash_hmac. `salt` is 16 bytes. Reset to hashed password on
    //   successful login. As of 2025 the code to check legacy hashed passwords
    //   has been removed.
    //
    // Password checking guiding principles
    // * Contactdb password generally takes preference. On successful signin
    //   using contactdb password, local password is reset to "".

    /** @param string $input
     * @return bool */
    static function valid_password($input) {
        return strlen($input) > 5
            && trim($input) === $input
            && strlen($input) <= 72;
    }

    /** @return array{string,string} */
    private function effective_passwords() {
        assert(($this->_slice & self::SLICEBIT_PASSWORD) === 0);
        $cdbu = $this->cdb_user();
        $cdbpw = $cdbu ? (string) $cdbu->password : "";
        if ($this->contactId <= 0
            || ($cdbpw !== "" && $cdbu->passwordTime >= $this->passwordTime)) {
            return [$cdbpw, ""];
        }
        return [$cdbpw, (string) $this->password];
    }

    /** @return bool */
    function password_unset() {
        list($cdbpw, $localpw) = $this->effective_passwords();
        return ($cdbpw === "" || str_starts_with($cdbpw, " unset"))
            && ($localpw === "" || str_starts_with($localpw, " unset"));
    }

    /** @return bool */
    function can_use_password() {
        if ($this->conf->external_login()) {
            return false;
        }
        list($cdbpw, $localpw) = $this->effective_passwords();
        return ($cdbpw !== ""
                && ($cdbpw[0] !== " " || $cdbpw[1] === "\$"))
            || ($localpw !== ""
                && ($localpw[0] !== " " || $localpw[1] === "\$")
                && ($cdbpw === "" || str_starts_with($cdbpw, " unset")));
    }

    /** @return bool */
    function can_reset_password() {
        // unlike mail and the contact database, this does not follow from the
        // address: an account with no password can otherwise reset one
        if ($this->conf->external_login()
            || $this->security_locked()
            || $this->is_deleted()
            || $this->is_bot()) {
            return false;
        }
        list($cdbpw, $localpw) = $this->effective_passwords();
        return !str_starts_with($cdbpw, " nologin")
            && !str_starts_with($localpw, " nologin");
    }


    /** @param string $input
     * @param string $pwhash
     * @return bool */
    private function check_hashed_password($input, $pwhash) {
        if ($input == ""
            || $input === "*"
            || (string) $pwhash === ""
            || $pwhash === "*") {
            return false;
        } else if ($pwhash[0] !== " ") {
            return hash_equals($pwhash, $input);
        } else if ($pwhash[1] === "\$") {
            return password_verify($input, substr($pwhash, 2));
        }
        return false;
    }

    /** @return int|string */
    private function password_hash_method() {
        $phm = $this->conf->opt["passwordHashMethod"] ?? null;
        if ($phm !== null && in_array($phm, password_algos(), true)) {
            return $phm;
        }
        return PASSWORD_DEFAULT;
    }

    /** @param string $hash
     * @return bool */
    private function password_needs_rehash($hash) {
        return $hash === ""
            || $hash[0] !== " "
            || $hash[1] !== "\$"
            || password_needs_rehash(substr($hash, 2), $this->password_hash_method());
    }

    /** @param string $input
     * @return string */
    private function hash_password($input) {
        return " \$" . password_hash($input, $this->password_hash_method());
    }

    /** @param string $input
     * @return array{ok:true,user:$this,usec:list<UserSecurityEvent>}|array{ok:false,usec?:list<UserSecurityEvent>} */
    function check_password_info($input) {
        assert(!$this->conf->external_login());
        assert($this->_slice === 0);
        // a bot has no interactive credentials, whatever is stored
        if ($this->is_bot()) {
            return ["ok" => false, "email" => true, "disabled" => true, "bot" => true];
        }
        $cdbu = $this->cdb_user();
        list($cdbpw, $localpw) = $this->effective_passwords();

        // check passwords
        $local_ok = $localpw && $this->check_hashed_password($input, $localpw);
        $cdb_ok = $cdbpw && $this->check_hashed_password($input, $cdbpw);

        // invalid passwords cannot be used to log in
        if (trim($input) === "") {
            return ["ok" => false, "nopw" => true];
        } else if ($input === "0" || $input === "*") {
            return ["ok" => false, "invalid" => true];
        }

        // users with reset passwords cannot log in
        if (str_starts_with($cdbpw, " reset")
            || (!$cdb_ok && str_starts_with($localpw, " reset"))) {
            return ["ok" => false, "reset" => true];
        }

        // users with nologin passwords cannot log in
        if (str_starts_with($cdbpw, " nologin")
            || (!$cdb_ok && str_starts_with($localpw, " nologin"))) {
            return ["ok" => false, "email" => true, "disabled" => true];
        }

        // deleted users cannot log in
        if (($cdbu && $cdbu->is_deleted())
            || $this->is_deleted()) {
            return ["ok" => false, "email" => true, "noaccount" => true, "deleted" => true];
        }

        // users with unset passwords cannot log in
        // This logic should match Contact::password_unset().
        if (($cdbpw === "" || str_starts_with($cdbpw, " unset"))
            && ($localpw === "" || str_starts_with($localpw, " unset"))) {
            if (($this->contactId > 0 && !$this->is_dormant())
                || ($cdbu && !$cdbu->is_dormant())) {
                return ["ok" => false, "email" => true, "unset" => true, "can_reset" => $this->can_reset_password()];
            }
            return ["ok" => false, "email" => true, "noaccount" => true];
        }

        // deny if no match
        if (!$cdb_ok && !$local_ok) {
            $x = [
                "ok" => false, "invalid" => true,
                "usec" => [UserSecurityEvent::make($this->email)->set_success(false)],
                "can_reset" => $this->can_reset_password()
            ];
            // report information about passwords
            if ($localpw) {
                if ($localpw[0] === " "
                    && $localpw[1] !== "$") {
                    $x["local_password"] = $localpw;
                }
                if ($this->passwordTime > 0) {
                    $x["local_password_age"] = ceil((Conf::$now - $this->passwordTime) / 8640) / 10;
                }
            }
            if ($cdbpw !== "") {
                if ($cdbpw[0] === " "
                    && $cdbpw[1] !== "$") {
                    $x["cdb_password"] = $cdbpw;
                }
                if ($cdbu->passwordTime > 0) {
                    $x["cdb_password_age"] = ceil((Conf::$now - $cdbu->passwordTime) / 8640) / 10;
                }
            }
            return $x;
        }

        // disabled users cannot log in
        // (NB all `anonymous` users should be disabled)
        if (($this->contactId > 0 && $this->is_disabled())
            || ($cdbu && $cdbu->is_disabled())) {
            return ["ok" => false, "email" => true, "disabled" => true];
        }

        // otherwise, the login attempt succeeds

        // create cdb user
        if (!$cdbu && $this->conf->contactdb()) {
            $this->update_cdb();
            $cdbu = $this->cdb_user();
        }

        // update cdb password
        if ($cdb_ok
            || ($cdbu && $cdbpw === "")) {
            if (!$cdb_ok || $this->password_needs_rehash($cdbpw)) {
                $cdbu->set_prop("password", $this->hash_password($input));
            }
            if (!$cdb_ok || !$cdbu->passwordTime) {
                $cdbu->set_prop("passwordTime", Conf::$now);
            }
            $cdbu->set_prop("passwordUseTime", Conf::$now);
            $cdbu->save_prop();

            // clear local password
            if ($this->contactId > 0 && $localpw !== "") {
                $this->set_prop("password", "");
                $this->set_prop("passwordTime", Conf::$now);
                $this->set_prop("passwordUseTime", Conf::$now);
                $this->save_prop();
                $local_ok = false;
            }
        }

        // update local password
        if ($local_ok) {
            if ($this->password_needs_rehash($localpw)) {
                $this->set_prop("password", $this->hash_password($input));
            }
            if (!$this->passwordTime) {
                $this->set_prop("passwordTime", Conf::$now);
            }
            $this->set_prop("passwordUseTime", Conf::$now);
            $this->save_prop();

            // complain about local password use
            if ($cdbu) {
                $t0 = $this->passwordTime ? ceil((Conf::$now - $this->passwordTime) / 8640) / 10 : -1;
                $t1 = $cdbu->passwordTime ? ceil((Conf::$now - $cdbu->passwordTime) / 8640) / 10 : -1;
                error_log("{$this->conf->dbname}: user {$this->email}: signing in with local password, which is " . ($this->passwordTime < $cdbu->passwordTime ? "older" : "newer") . " than cdb [{$t0}d/{$t1}d]");
            }
        }

        return [
            "ok" => true, "user" => $this,
            "usec" => [UserSecurityEvent::make($this->email)]
        ];
    }

    /** @param string $input
     * @return bool */
    function check_password($input) {
        $x = $this->check_password_info($input);
        return $x["ok"];
    }

    /** @param string $new */
    function change_password($new) {
        assert(!$this->conf->external_login());
        assert($new !== null);

        if ($new && $new[0] !== " ") {
            $hash = $this->hash_password($new);
            $use_time = Conf::$now;
        } else {
            $hash = $new;
            $use_time = 0;
        }

        // prefer to store passwords in cdb
        $cdbu = $this->cdb_user();
        $saveu = $cdbu ?? ($this->contactId ? $this : null);
        if ($saveu) {
            $saveu->set_prop("password", $hash);
            $saveu->set_prop("passwordTime", Conf::$now);
            $saveu->set_prop("passwordUseTime", $use_time);
            $saveu->set_prop("cflags", $saveu->cflags & ~self::CF_PLACEHOLDER);
            $saveu->save_prop();
        }
        if ($saveu !== $this && $this->contactId) {
            if ((string) $this->password !== "") {
                $this->set_prop("password", "");
                $this->set_prop("passwordTime", Conf::$now);
                $this->set_prop("passwordUseTime", $use_time);
            }
            $this->set_prop("cflags", $this->cflags & ~self::CF_PLACEHOLDER);
            $this->save_prop();
        }
        $this->conf->call_hooks("change_password", $this, null);
    }


    /** @return HotCRPMailPreparation */
    function prepare_mail($template, $rest = []) {
        return (new HotCRPMailer($this->conf->root_user(), $this, $rest))
            ->prepare($template, $rest);
    }


    function mark_login() {
        // at least one login every 30 days is marked as activity
        if ((int) $this->activity_at <= Conf::$now - 2592000
            || (($cdbu = $this->cdb_user())
                && ((int) $cdbu->activity_at <= Conf::$now - 2592000))) {
            $this->mark_activity(0);
        }
    }

    /** @param int $allowance */
    function mark_activity($allowance = 7200) {
        if ($this->is_anonymous_user()) {
            return;
        }
        if ($this->contactId
            && (!$this->activity_at || $this->activity_at < Conf::$now - $allowance)) {
            $this->conf->ql("update ContactInfo set lastLogin=? where contactId=?", Conf::$now, $this->contactId);
            $this->update_cdb_roles();
        }
        $this->activity_at = Conf::$now;
    }

    /** @param string $text
     * @param null|int|PaperInfo|list<int|PaperInfo> $pids */
    function log_activity($text, $pids = null) {
        $this->mark_activity();
        if (!$this->is_anonymous_user()) {
            $this->conf->log_for($this, $this, $text, $pids);
        }
    }

    /** @param null|int|Contact $dest_user
     * @param string $text
     * @param null|int|PaperInfo|list<int|PaperInfo> $pids */
    function log_activity_for($dest_user, $text, $pids = null) {
        $this->mark_activity();
        if (!$this->is_anonymous_user()) {
            $this->conf->log_for($this, $dest_user, $text, $pids);
        }
    }

    /** Log an action unless an identical entry was logged recently. Activity
     * is marked only when an entry is logged.
     * @param null|int|Contact $dest_user
     * @param string $text
     * @param null|int|PaperInfo|list<int|PaperInfo> $pids */
    function log_activity_dedup_for($dest_user, $text, $pids = null) {
        $this->mark_activity();
        if (!$this->is_anonymous_user()) {
            $this->conf->log_for($this, $dest_user, $text, $pids, true);
        }
    }


    // HotCRP roles

    static function update_rights() {
        ++self::$rights_version;
    }

    function update_my_rights() {
        if ($this->contactId > 0) {
            self::update_rights();
        } else {
            $this->contactXid = self::$next_xid--;
            $this->_rights_version = self::$rights_version - 1;
        }
        $this->_scope = $this->_scope ?? $this->_base_scope();
        $this->_last_rights = null;
    }

    function check_rights_version() {
        if ($this->_rights_version === self::$rights_version) {
            return;
        }
        $this->role_mask = self::ROLE_DBMASK;
        $this->roles = $this->roles & self::ROLE_DBMASK;
        $this->_session_roles = $this->roles;
        $this->_conflict_types = $this->_can_view_pc = null;
        $this->_has_approvable = $this->_authored_papers = null;
        $this->_dangerous_track_mask = $this->_root_user ? 0 : null;
        $this->_rights_version = self::$rights_version;
    }

    /** @param int $mask
     * @return int */
    private function session_roles($mask) {
        if ($this->_rights_version === self::$rights_version
            && ($this->role_mask & $mask) === $mask) {
            return $this->_session_roles & $mask;
        }
        $this->check_rights_version();
        $smask = $mask & ~$this->role_mask;
        if (($smask & self::ROLE_AUREMASK) !== 0) {
            $this->_set_author_reviewer_roles();
        }
        if (($smask & self::ROLE_METAREVIEWER) !== 0) {
            $this->_set_metareviewer_roles();
        }
        if (($smask & self::ROLE_OUTSTANDING_REVIEW) !== 0) {
            $this->_set_outstanding_review_roles();
        }
        if (($smask & self::ROLE_OUTSTANDING_REQUEST) !== 0) {
            $this->_set_outstanding_request_roles();
        }
        if (($smask & self::ROLE_LEAD) !== 0) {
            $this->_set_lead_roles();
        }
        if (($smask & self::ROLE_MANAGER) !== 0) {
            $this->_set_manager_roles();
        }
        if (($smask & self::ROLE_VIEW_SOME_REVIEW) !== 0) {
            $this->_set_view_some_review_roles();
        }
        if (($smask & self::ROLE_VIEW_SOME_REVIEW_ID) !== 0) {
            $this->_set_view_some_review_id_roles();
        }
        return $this->_session_roles & $mask;
    }

    private function _set_author_reviewer_roles() {
        $this->role_mask |= self::ROLE_AUREMASK;
        $this->roles &= ~self::ROLE_AUREMASK;
        $this->_session_roles &= ~self::ROLE_AUREMASK;
        // Load from database
        $this->_conflict_types = [];
        if ($this->contactId > 0) {
            $qs = [
                "(select group_concat(paperId, ' ', conflictType) from PaperConflict where contactId=?)",
                "exists (select * from PaperReview where contactId=? and reviewType>0)"
            ];
            $qv = [$this->contactId, $this->contactId];
            if ($this->isPC) {
                $qs[] = "exists (select * from PaperReview where requestedBy=? and reviewType>0 and reviewType<=" . REVIEW_PC . " and contactId!=?)";
                array_push($qv, $this->contactId, $this->contactId);
            } else {
                $qs[] = "0";
            }
            if ($this->_review_tokens) {
                $qs[] = "exists (select * from PaperReview where reviewToken?a)";
                $qv[] = $this->_review_tokens;
            } else {
                $qs[] = "0";
            }
            $result = $this->conf->qe_apply("select " . join(", ", $qs), $qv);
            if (($row = $result->fetch_row())) {
                if ($row[0] !== null) {
                    foreach (explode(",", $row[0]) as $pc) {
                        $sp = strpos($pc, " ");
                        $ct = (int) substr($pc, $sp + 1);
                        $this->_conflict_types[(int) substr($pc, 0, $sp)] = $ct;
                        if ($ct >= CONFLICT_AUTHOR) {
                            $this->roles |= self::ROLE_AUTHOR;
                        }
                    }
                }
                $this->roles |= ($row[1] > 0 ? self::ROLE_REVIEWER : 0)
                    | ($row[2] > 0 ? self::ROLE_REQUESTER : 0);
                $this->_session_roles |= ($this->roles & self::ROLE_AUREMASK)
                    | ($row[3] > 0 ? self::ROLE_REVIEWER : 0);
            }
            Dbl::free($result);
        }

        // Update contact information from capabilities
        if ($this->_capabilities) {
            foreach ($this->_capabilities as $k => $v) {
                if (str_starts_with($k, "@av") && $v) {
                    $this->_session_roles |= self::ROLE_AUTHOR;
                } else if (str_starts_with($k, "@ra") && $v) {
                    $this->_session_roles |= self::ROLE_REVIEWER;
                }
            }
        }
    }

    private function _set_metareviewer_roles() {
        $this->role_mask |= self::ROLE_METAREVIEWER;
        if ($this->isPC
            && $this->conf->setting("metareviews")
            && !!$this->conf->fetch_ivalue("select exists (select * from PaperReview where contactId={$this->contactId} and reviewType=" . REVIEW_META . ")")) {
            $this->_session_roles |= self::ROLE_METAREVIEWER;
        }
    }

    private function _set_outstanding_review_roles() {
        $this->role_mask |= self::ROLE_OUTSTANDING_REVIEW;
        if ($this->has_review()
            && $this->conf->fetch_ivalue("select exists (select * from PaperReview join Paper using (paperId) where Paper.timeSubmitted>0 and " . $this->act_reviewer_sql("PaperReview", true) . " and reviewNeedsSubmit!=0)")) {
            $this->_session_roles |= self::ROLE_OUTSTANDING_REVIEW;
        }
    }

    private function _set_outstanding_request_roles() {
        $this->role_mask |= self::ROLE_OUTSTANDING_REQUEST;
        if ($this->has_email()
            && $this->conf->fetch_ivalue("select exists (select * from ReviewRequest where email=?) from dual", $this->email)) {
            $this->_session_roles |= self::ROLE_OUTSTANDING_REQUEST;
        }
    }

    private function _set_lead_roles() {
        $this->role_mask |= self::ROLE_LEAD;
        if ($this->contactXid > 0
            && $this->isPC
            && $this->conf->has_any_lead_or_shepherd()
            && $this->conf->fetch_ivalue("select exists (select * from Paper where leadContactId=?)", $this->contactXid)) {
            $this->_session_roles |= self::ROLE_LEAD;
        }
    }

    private function _set_manager_roles() {
        $this->role_mask |= self::ROLE_MANAGER;
        if ($this->privChair) {
            $this->_session_roles |= self::ROLE_TRACK_MANAGER;
        } else if ($this->contactXid <= 0 || !$this->isPC) {
            // nothing
        } else if ($this->conf->check_any_admin_tracks($this)) {
            $this->_session_roles |= self::ROLE_TRACK_MANAGER;
        } else if ($this->conf->has_any_manager()
                   && $this->conf->fetch_ivalue("select exists (select * from Paper where managerContactId=?)", $this->contactXid) > 0) {
            $this->_session_roles |= self::ROLE_ASSIGNED_MANAGER;
        }
    }

    private function _set_view_some_review_roles() {
        $this->role_mask |= self::ROLE_VIEW_SOME_REVIEW;
        if ($this->is_reviewer()
            || ($this->is_author()
                && ($this->conf->_au_seerev
                    || $this->conf->any_response_open === 2
                    || ($this->conf->any_response_open === 1
                        && !empty($this->relevant_response_rounds()))))) {
            $this->_session_roles |= self::ROLE_VIEW_SOME_REVIEW;
        }
    }

    private function _set_view_some_review_id_roles() {
        $this->role_mask |= self::ROLE_VIEW_SOME_REVIEW_ID;
        $overrides = $this->set_overrides(self::OVERRIDE_SCOPE);
        if ($this->is_manager()
            || (!$this->conf->is_review_blind(null)
                && $this->is_author()
                && $this->session_roles(self::ROLE_VIEW_SOME_REVIEW) !== 0)) {
            $this->_session_roles |= self::ROLE_VIEW_SOME_REVIEW_ID;
        } else {
            $tags = "";
            if (($t = $this->conf->permissive_track_tag_for($this, Track::VIEWREVID))) {
                $tags = " {$t}#0 ";
            }
            if ($this->isPC) {
                $rtype = $this->is_metareviewer() ? REVIEW_META : REVIEW_PC;
            } else {
                $rtype = $this->is_reviewer() ? REVIEW_EXTERNAL : 0;
            }
            $prow = PaperInfo::make_permissive_reviewer($this, $rtype, $tags);
            if ($this->can_view_review_identity($prow, null)) {
                $this->_session_roles |= self::ROLE_VIEW_SOME_REVIEW_ID;
            }
        }
        $this->set_overrides($overrides);
    }


    /** @return bool */
    function is_author() {
        return $this->session_roles(self::ROLE_AUTHOR) !== 0;
    }

    /** @return PaperInfoSet */
    function authored_papers() {
        $this->check_rights_version();
        if ($this->_authored_papers === null) {
            if ($this->is_author()) {
                $this->_authored_papers = $this->paper_set(["author" => true, "tags" => true]);
            } else {
                $this->_authored_papers = new PaperInfoSet($this->conf);
            }
        }
        return $this->_authored_papers;
    }

    /** @return bool */
    function has_authored_papers() {
        $this->check_rights_version();
        return $this->_authored_papers !== null;
    }

    /** @return associative-array<int,int> */
    function conflict_types() {
        $this->session_roles(self::ROLE_AUTHOR); // which also sets _conflict_types
        return $this->_conflict_types;
    }

    /** @return bool */
    function has_review() {
        return $this->session_roles(self::ROLE_REVIEWER) !== 0;
    }

    /** @return bool */
    function is_reviewer() {
        return $this->isPC || $this->has_review();
    }

    /** @return bool */
    function is_metareviewer() {
        return $this->session_roles(self::ROLE_METAREVIEWER) !== 0;
    }

    /** @return int */
    function cdb_roles() {
        // see also ConfInvariants::generate_cdb_roles
        if ($this->is_disabled()) {
            return 0;
        }
        $this->session_roles(self::ROLE_CDBMASK);
        return $this->roles & self::ROLE_CDBMASK;
    }

    /** @return bool */
    function has_app() {
        return ($this->roles & self::ROLE_HASAPP) !== 0;
    }

    /** Record that this user has authorized an OAuth client here.
     * @return void */
    function mark_has_app() {
        if ($this->contactId > 0
            && ($this->roles & self::ROLE_HASAPP) === 0) {
            $this->save_roles(($this->roles & self::ROLE_DBMASK) | self::ROLE_HASAPP, null);
        }
    }

    /** @return bool */
    function has_outstanding_review() {
        return $this->session_roles(self::ROLE_OUTSTANDING_REVIEW) !== 0;
    }

    /** @return bool */
    function has_outstanding_request() {
        return $this->session_roles(self::ROLE_OUTSTANDING_REQUEST) !== 0;
    }

    /** @return bool */
    function is_requester() {
        return $this->session_roles(self::ROLE_REQUESTER) !== 0;
    }

    /** @return bool */
    function is_discussion_lead() {
        return $this->session_roles(self::ROLE_LEAD) !== 0;
    }

    /** @return bool */
    function is_track_manager() {
        return $this->privChair
            || $this->session_roles(self::ROLE_TRACK_MANAGER) !== 0;
    }

    /** @return bool */
    function is_manager() {
        return $this->privChair
            || $this->session_roles(self::ROLE_MANAGER) !== 0;
    }

    /** Return the tags of the tracks this user administers, or null if they
     * administer the default track, whose papers no tag list describes.
     * @return ?list<string> */
    function managed_track_tags() {
        if ($this->privChair) {
            return null;
        }
        $t = [];
        if ($this->is_track_manager()) {
            foreach ($this->conf->track_list() as $tr) {
                if (!$tr->perm[Track::ADMIN]
                    || !$this->has_permission($tr->perm[Track::ADMIN])) {
                    continue;
                } else if ($tr->is_default) {
                    return null;
                }
                $t[] = $tr->tag;
            }
        }
        return $t;
    }

    /** @return bool */
    function has_review_pending_approval($my_request_only = false) {
        $this->check_rights_version();
        if ($this->_has_approvable === null) {
            $this->_has_approvable = 0;
            if ($this->conf->ext_subreviews > 1) {
                if ($this->is_manager()) {
                    $search = new PaperSearch($this, "re:pending-approval OR (has:proposal admin:me) HIGHLIGHT:pink re:pending-my-approval HIGHLIGHT:green re:pending-approval HIGHLIGHT:yellow (has:proposal admin:me)");
                    if (($hmap = $search->highlights_by_paper_id())) {
                        $colors = call_user_func_array("array_merge", array_values($hmap));
                        if (in_array("pink", $colors, true)) {
                            $this->_has_approvable |= 3;
                        } else if (in_array("green", $colors, true)) {
                            $this->_has_approvable |= 1;
                        }
                        if (in_array("yellow", $colors, true)) {
                            $this->_has_approvable |= 4;
                        }
                    }
                } else if ($this->is_requester()
                           && $this->conf->fetch_ivalue("select exists (select * from PaperReview where reviewType=" . REVIEW_EXTERNAL . " and reviewSubmitted<=0 and timeApprovalRequested>0 and requestedBy={$this->contactId})")) {
                    $this->_has_approvable = 2;
                }
            } else if ($this->is_manager()) {
                $search = new PaperSearch($this, "has:proposal admin:me");
                if ($search->paper_ids()) {
                    $this->_has_approvable = 4;
                }
            }
        }
        $flag = $my_request_only ? 2 : 3;
        return ($this->_has_approvable & $flag) !== 0;
    }

    /** @return bool */
    function has_proposal_pending() {
        $this->has_review_pending_approval();
        return ($this->_has_approvable & 4) !== 0;
    }


    // scopes

    /** @return bool */
    function has_scope() {
        return !!$this->_scope;
    }

    /** @return ?TokenScope */
    function scope() {
        return $this->_scope;
    }

    /** A TokenScope argument must have been created for a user (as by
     * TokenScope::parse); it is stored as is, so its subset selectors are
     * evaluated as that user, which need not be `$this`.
     *
     * @param null|string|TokenScope $s
     * @return $this */
    function set_scope($s = null) {
        if ($s instanceof TokenScope) {
            $scope = $s;
        } else if ((string) $s !== "") {
            $scope = TokenScope::parse($s, $this);
        } else {
            $scope = null;
        }
        $scope = $scope ?? $this->_base_scope();
        if ($scope !== $this->_scope) {
            $this->_scope = $scope;
            $this->update_my_rights();
            $this->_dangerous_track_mask = null;
        }
        return $this;
    }

    /** Return the base TokenScope suitable for this user. This is used when
     * no explicit scope is given. It's `null` unless this Contact object has
     * special permissions set (hidden papers, capabilities, review tokens),
     * in which case we require a unique TokenScope object.
     *
     * @return ?TokenScope */
    private function _base_scope() {
        if (empty($this->hidden_papers)
            && empty($this->_capabilities)
            && empty($this->_review_tokens)) {
            return null;
        }
        return new TokenScope(~0, null, $this);
    }

    /** @param int $scope
     * @param ?PaperInfo $prow
     * @return bool */
    function scope_allows($scope, $prow = null) {
        return !$this->_scope
            || ($this->_overrides & self::OVERRIDE_SCOPE) !== 0
            || $this->_scope->allows($scope, $prow);
    }

    /** @param int $scope
     * @param ?PaperInfo $prow
     * @return ?FailureReason */
    function perm_scope_allows($scope, $prow = null) {
        if ($this->scope_allows($scope, $prow)) {
            return null;
        }
        return $prow
            ? $prow->failure_reason(["scope" => $scope])
            : new FailureReason($this->conf, ["scope" => $scope]);
    }

    /** @param int $scope
     * @return bool */
    function scope_allows_some($scope) {
        return !$this->_scope
            || ($this->_overrides & self::OVERRIDE_SCOPE) !== 0
            || $this->_scope->allows_some($scope);
    }

    /** Return the reasons `$perm` would fail if the token's scope allowed
     * it, plus a note that the scope requires `$bits`.
     * @param int $bits
     * @param callable():(?FailureReason) $permfunc
     * @param ?array<string,mixed> $rest
     * @return FailureReason */
    private function scope_failure_reason(PaperInfo $prow, $bits, $permfunc, $rest = null) {
        $overrides = $this->add_overrides(self::OVERRIDE_SCOPE);
        try {
            $fr = $permfunc() ?? $prow->failure_reason($rest);
        } finally {
            $this->set_overrides($overrides);
        }
        $fr["scope"] = $bits;
        return $fr;
    }


    // review tokens

    /** @return list<int> */
    function review_tokens() {
        return $this->_review_tokens ?? [];
    }

    /** @return int|false */
    function active_review_token_for(PaperInfo $prow, ?ReviewInfo $rrow = null) {
        if ($this->_review_tokens !== null) {
            foreach ($rrow ? [$rrow] : $prow->all_reviews() as $rr) {
                if ($rr->reviewToken !== 0
                    && in_array($rr->reviewToken, $this->_review_tokens, true))
                    return $rr->reviewToken;
            }
        }
        return false;
    }

    /** @param false|int $token
     * @param bool $on
     * @param ?Qrequest $qreq */
    function change_review_token($token, $on, $qreq = null) {
        assert(($token === false && $on === false) || is_int($token));
        $this->_review_tokens = $this->_review_tokens ?? [];
        $old_ntokens = count($this->_review_tokens);
        if (!$on && $token === false) {
            $this->_review_tokens = [];
        } else {
            $pos = array_search($token, $this->_review_tokens);
            if (!$on && $pos !== false) {
                array_splice($this->_review_tokens, $pos, 1);
            } else if ($on && $pos === false && $token != 0) {
                $this->_review_tokens[] = $token;
            }
        }
        $new_ntokens = count($this->_review_tokens);
        if ($new_ntokens === 0) {
            $this->_review_tokens = null;
        }
        if ($new_ntokens !== $old_ntokens) {
            $this->update_my_rights();
            if ($qreq) {
                assert($qreq->user() === $this);
                if ($this->_review_tokens !== null) {
                    $qreq->set_csession("rev_tokens", $this->_review_tokens);
                } else {
                    $qreq->unset_csession("rev_tokens");
                }
            }
        }
        return $new_ntokens !== $old_ntokens;
    }


    // topic interests

    /** @return array<int,int> */
    function topic_interest_map() {
        if ($this->_topic_interest_map === null) {
            if ($this->contactId <= 0 || !$this->conf->has_topics()) {
                $this->_topic_interest_map = [];
            } else if (($this->roles & self::ROLE_PCLIKE)
                       && $this !== Contact::$main_user
                       && ($pcm = $this->conf->pc_members())
                       && $this === ($pcm[$this->contactId] ?? null)) {
                self::load_topic_interests($pcm);
            } else {
                $result = $this->conf->qe("select topicId, interest from TopicInterest where contactId={$this->contactId} and interest!=0");
                $this->_topic_interest_map = Dbl::fetch_iimap($result);
                $this->_sort_topic_interests();
            }
        }
        return $this->_topic_interest_map;
    }

    function invalidate_topic_interests() {
        $this->_topic_interest_map = null;
    }

    /** @param Contact[] $contacts */
    static function load_topic_interests($contacts) {
        $cbyid = [];
        foreach ($contacts as $c) {
            $c->_topic_interest_map = [];
            $cbyid[$c->contactId] = $c;
        }
        if (!empty($cbyid)) {
            $result = current($cbyid)->conf->qe("select contactId, topicId, interest from TopicInterest where interest!=0 order by contactId");
            $c = null;
            while (($row = $result->fetch_row())) {
                if (!$c || $c->contactId != $row[0]) {
                    $c = $cbyid[(int) $row[0]] ?? null;
                }
                if ($c) {
                    $c->_topic_interest_map[(int) $row[1]] = (int) $row[2];
                }
            }
            Dbl::free($result);
        }
        foreach ($contacts as $c) {
            $c->_sort_topic_interests();
        }
    }

    private function _sort_topic_interests() {
        $this->conf->topic_set()->ksort($this->_topic_interest_map);
    }


    // permissions policies

    /** @return int */
    function dangerous_track_mask() {
        if ($this->_dangerous_track_mask !== null) {
            return $this->_dangerous_track_mask;
        }
        $confpdf = 0;
        if ($this->isPC && !$this->privChair) {
            $confpdf = $this->conf->setting("pc_confpdf") ?? 0;
        }
        $this->_dangerous_track_mask = $this->conf->dangerous_track_mask($this);
        // We don’t use `$this->scope_allows()` because there’s a chance
        // `($this->overrides() & Contact::OVERRIDE_SCOPE)`, and
        // dangerous_track_mask() (which must be conservative) must obey the
        // non-overridden scope.
        if ($confpdf > 1
            || $this->hidden_papers
            || ($this->_scope && !$this->_scope->allows(TS::S_SUB_READ))) {
            $this->_dangerous_track_mask |= Track::FM_VIEWPDF;
        } else if ($confpdf > 0
                   || ($this->_scope && !$this->_scope->allows(TS::S_DOC_READ))) {
            $this->_dangerous_track_mask |= 1 << Track::VIEWPDF;
        }
        return $this->_dangerous_track_mask;
    }

    /** @param PaperInfo $prow
     * @param PaperContactInfo $ci
     * @return bool */
    private function _compute_rights_allow_admin_0($prow, $ci) {
        // Already checked isPC; independent of scope, capabilities, etc.
        // (those are checked later)
        return $this->_root_user
            || $prow->managerContactId === $this->contactXid
            || ($this->privChair
                && (!$prow->managerContactId
                    || $ci->conflictType <= CONFLICT_MAXUNCONFLICTED)
                && (($this->dangerous_track_mask() & Track::FM_VIEWADMIN) === 0
                    || ($this->conf->check_tracks($prow, $this, Track::VIEW)
                        && $this->conf->check_tracks($prow, $this, Track::ADMIN))))
            || ($this->is_track_manager()
                && (!$prow->managerContactId
                    || $ci->conflictType <= CONFLICT_MAXUNCONFLICTED)
                && $this->conf->check_admin_tracks($prow, $this));
    }

    /** @param PaperInfo $prow
     * @param PaperContactInfo $ci
     * @param bool $forceShow
     * @return int */
    private function _compute_rights_set1($prow, $ci, $forceShow) {
        assert(($ci->ciflags & ~PCI::CIFM_SET0) === 0);
        $cif = $ci->ciflags | PCI::CIF_SET1;
        $hidden = isset($this->hidden_papers[$prow->paperId]);

        // check scope
        $ci->scope = $this->_scope;
        if (($this->_overrides & self::OVERRIDE_SCOPE) !== 0) {
            $ci->scope_bits = ~0;
        } else if ($hidden) {
            $ci->scope_bits = 0;
        } else if ($this->_scope) {
            $ci->scope_bits = $this->_scope->bits($prow);
        } else {
            $ci->scope_bits = ~0;
        }

        // hidden papers are always hidden from view
        if ($hidden) {
            return $cif;
        }

        $ci->ciflags |= PCI::CIF_RECURSION;

        // check read scope
        $sub_read_scope = ($ci->scope_bits & TS::S_SUB_READ) !== 0;
        if (!$sub_read_scope) {
            $ci->scope_bits &= ~TS::S_DOC_READ;
        }
        $allow_administer = $sub_read_scope
            && ($cif & PCI::CIF_ALLOW_ADMIN_0) !== 0;
        if ($allow_administer) {
            $cif |= PCI::CIF_ALLOW_ADMIN;
            if (($ci->scope_bits & TS::S_SUB_ADMIN) !== 0) {
                $cif |= PCI::CIF_ALLOW_MANAGE;
            }
        }

        // check current administration status
        $can_administer = $allow_administer
            && ($ci->conflictType <= CONFLICT_MAXUNCONFLICTED || $forceShow);
        if ($can_administer) {
            $cif |= PCI::CIF_IS_ADMIN;
        }

        // check PC tracking
        // (see also pc_assignable*)
        $tracks = $this->conf->has_tracks();
        $am_lead = $this->isPC
            && $prow->leadContactId === $this->contactXid;
        $isPC = $this->isPC
            && $sub_read_scope
            && (!$tracks
                || $ci->reviewType >= REVIEW_PC
                || $am_lead
                || !$this->conf->check_track_view_sensitivity()
                || $this->conf->check_tracks($prow, $this, Track::VIEW))
            && ($ci->conflictType <= CONFLICT_MAXUNCONFLICTED
                || $this->privChair
                || $this->conf->allow_conflicted_pc_view());

        // check whether PC privileges apply
        $allow_pc_broad = $allow_administer || $isPC;
        if ($allow_pc_broad) {
            $cif |= PCI::CIF_ALLOW_PC_BROAD;
        }
        $allow_pc = $can_administer
            || ($isPC && $ci->conflictType <= CONFLICT_MAXUNCONFLICTED);
        if ($allow_pc) {
            $cif |= PCI::CIF_ALLOW_PC;
        }

        // review tokens lend their reviews’ roles
        if ($this->_review_tokens !== null) {
            foreach ($prow->reviews_by_user(0, $this->_review_tokens) as $rrow) {
                $ci->mark_review($rrow);
            }
        }

        // check review accept capability
        if ($ci->reviewType == 0
            && $this->_capabilities !== null
            && ($ru = $this->reviewer_capability_user($prow->paperId))
            && ($rci = $prow->contact_info($ru))
            && $rci->conflictType <= CONFLICT_MAXUNCONFLICTED) {
            // A review-accept link lends its reviewer's role so the holder can
            // read and write their own review. For a PC reviewer, confine the
            // link to that review (CIF_VIA_CAPABILITY): a signed-out holder
            // must not inherit external reviewers' laxer view of OTHER reviews.
            $ci->reviewType = $rci->reviewType;
            $ci->reviewRound = $rci->reviewRound;
            $ci->review_status = $rci->review_status ? : PCI::CIRS_DECLINED;
            if (!$allow_pc_broad && $ru->is_pc_member()) {
                $cif |= PCI::CIF_VIA_CAPABILITY;
            }
        }

        // check author allowance (an administrator who is not an author
        // needs `submeta:admin` scope)
        if ((($cif & PCI::CIF_ALLOW_MANAGE) !== 0
             || $ci->conflictType >= CONFLICT_AUTHOR)
            && ($ci->scope_bits & TS::S_SUB_WRITE) !== 0) {
            $cif |= PCI::CIF_ALLOW_AUTHOR_EDIT;
        }

        // check author view state (includes capabilities)
        // (Broad PC permission and reviewer status take precedence over
        // an author-view capability.)
        $av_active = false;
        if ($ci->conflictType >= CONFLICT_AUTHOR) {
            $cif |= PCI::CIF_AUTHOR_VIEW;
        } else if ($this->_capabilities !== null
                   && ($this->_capabilities["@av{$prow->paperId}"] ?? null)) {
            $cif |= PCI::CIF_AUTHOR_VIEW;
            if (!$allow_pc_broad && $ci->review_status === 0) {
                $av_active = true;
            }
        }
        if ($ci->conflictType > CONFLICT_MAXUNCONFLICTED
            || $av_active) {
            $cif |= PCI::CIF_CONFLICT_VIEW;
        }
        $act_author_view = $sub_read_scope
            && !$forceShow
            && ($ci->conflictType >= CONFLICT_AUTHOR || $av_active);
        if ($allow_administer || $act_author_view) {
            $cif |= PCI::CIF_ALLOW_AUTHOR_VIEW;
        }
        if ($act_author_view) {
            $cif |= PCI::CIF_ACT_AUTHOR_VIEW;
        }

        // check decision visibility
        if ($can_administer) {
            $can_view_decision = true;
        } else if ($act_author_view) {
            $can_view_decision = $prow->can_author_view_decision();
        } else if ($allow_pc_broad
                   || ($ci->review_status > PCI::CIRS_UNSUBMITTED
                       && ($this->conf->setting("viewrev_ext") ?? 0) >= 0)) {
            $can_view_decision = $prow->can_author_view_decision()
                || $this->conf->time_reviewer_view_decision($allow_pc_broad, ($cif & PCI::CIF_CONFLICT_VIEW) !== 0);
        } else {
            $can_view_decision = false;
        }
        if ($can_view_decision) {
            $cif |= PCI::CIF_CAN_VIEW_DECISION;
        }

        // check paper & document visibility
        $docbit = ($ci->scope_bits & TS::S_DOC_READ) !== 0 ? PCI::CIF_VIEW_DOC : 0;
        if (!$sub_read_scope) {
            // cannot view
        } else if ($allow_administer
                   || $act_author_view
                   || ($ci->review_status > PCI::CIRS_DECLINED
                       && $prow->timeSubmitted != 0)) {
            $cif |= PCI::CIF_VIEW | $docbit;
        } else if ($this->privChair) {
            // `pc_confpdf` and PC view times don't apply to chairs
            if ($allow_pc_broad
                || ($this->dangerous_track_mask() & Track::FM_VIEW) === 0
                || $this->conf->check_tracks($prow, $this, Track::VIEW)) {
                $cif |= PCI::CIF_VIEW;
                if ($docbit !== 0
                    && (($this->dangerous_track_mask() & (1 << Track::VIEWPDF)) === 0
                        || $this->conf->check_tracks($prow, $this, Track::VIEWPDF))) {
                    $cif |= $docbit;
                }
            }
        } else {
            if ($allow_pc_broad
                && $this->conf->time_pc_view($prow, false)) {
                $v = $allow_pc ? 0 : $this->conf->setting("pc_confpdf") ?? 0;
            } else {
                $v = 2;
            }
            if ($v < 2 || $ci->review_status > 0) {
                $cif |= PCI::CIF_VIEW;
            }
            if ($docbit !== 0
                && $v < 1
                && $this->conf->check_tracks($prow, $this, Track::VIEWPDF)
                && $this->conf->time_pc_view($prow, true)) {
                $cif |= $docbit;
            }
        }

        return $cif;
    }

    /** @return PaperContactInfo */
    private function rights(PaperInfo $prow) {
        // short-circuit lookup
        if ($this->_last_rights
            && $this->_last_rights_paper === $prow
            && $this->_last_rights_version === self::$rights_version) {
            return $this->_last_rights;
        }

        $ci = $prow->contact_info($this);

        // check first whether administration is allowed
        if (($ci->ciflags & PCI::CIF_SET0) === 0) {
            $ci->ciflags |= PCI::CIF_SET0;
            if ($this->isPC
                && $this->_compute_rights_allow_admin_0($prow, $ci)) {
                $ci->ciflags |= PCI::CIF_ALLOW_ADMIN_0;
            }
        }

        // correct $forceShow
        $forceShow = ($ci->ciflags & PCI::CIF_ALLOW_ADMIN_0) !== 0
            && ($this->_overrides & self::OVERRIDE_CONFLICT) !== 0;
        $linkflags = 0;
        if ($forceShow) {
            $linkflags |= PCI::CIF_OVERRIDE_CONFLICT;
        }
        if (($this->_overrides & self::OVERRIDE_SCOPE) !== 0) {
            $linkflags |= PCI::CIF_OVERRIDE_SCOPE;
        }
        if ($this->has_capability()) {
            $linkflags |= PCI::CIF_HAS_CAPABILITY;
        }
        if ($linkflags !== 0 || $this->_scope !== $ci->scope) {
            $ci = $ci->get_linked_rights(($ci->ciflags & PCI::CIFM_SET0) | $linkflags, $this->_scope);
        }

        // set main rights
        if (($ci->ciflags & PCI::CIF_SET1) === 0) {
            $ci->__set_ciflags($this->_compute_rights_set1($prow, $ci, $forceShow));
        }

        $this->_last_rights = $ci;
        $this->_last_rights_paper = $prow;
        $this->_last_rights_version = self::$rights_version;
        return $ci;
    }

    /** @return PaperContactInfo */
    function __rights(PaperInfo $prow) {
        // public access point; to be avoided
        return $this->rights($prow);
    }

    /** @return bool
     *
     * Is this user allowed to administer all papers? Ignores token scope. */
    function allow_admin_all() {
        return $this->_root_user
            || ($this->privChair
                && !$this->conf->has_any_explicit_manager()
                && ($this->dangerous_track_mask() & Track::FM_VIEWADMIN) === 0);
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`, possibly after overriding
     * conflicts? Ignores token scope. */
    function allow_admin(PaperInfo $prow) {
        return $this->rights($prow)->allow_admin();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`? Implies `allow_admin($prow)`.
     * Ignores token scope but obeys conflicts. (If `!$u->is_admin($p)` but
     * `$u->allow_admin($p)`, then `$u->add_overrides(Contact::OVERRIDE_CONFLICT)`
     * will access admin privilege.) */
    function is_admin(PaperInfo $prow) {
        return $this->rights($prow)->is_admin();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow` only after overriding their
     * conflict? Ignores scope. */
    function has_overridable_conflict(PaperInfo $prow) {
        if (!$this->is_manager()) {
            return false;
        }
        $rights = $this->rights($prow);
        return $rights->allow_admin()
            && $rights->conflicted();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`, possibly after overriding
     * conflicts? Checks `submeta:admin` scope. */
    function allow_manage(PaperInfo $prow) {
        return $this->rights($prow)->allow_manage();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`’s reviews, possibly after
     * overriding conflicts? Checks `review:admin` scope. */
    function allow_manage_reviews(PaperInfo $prow) {
        return $this->rights($prow)->allow_manage_reviews();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`? Checks `submeta:admin` scope;
     * implies `allow_manage($prow)`; obeys conflicts. */
    function can_manage(PaperInfo $prow) {
        return $this->rights($prow)->can_manage();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`’s reviews? Checks
     * `review:admin` scope; implies `allow_manage_reviews($prow)`; obeys
     * conflicts. */
    function can_manage_reviews(PaperInfo $prow) {
        return $this->rights($prow)->can_manage_reviews();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`’s review preferences?
     * Checks `preference:admin` scope; obeys conflicts. */
    function can_manage_preferences(PaperInfo $prow) {
        return $this->rights($prow)->can_manage_preferences();
    }

    /** @return bool
     *
     * Is this user allowed to administer `$prow`’s tags? Checks
     * `tag:admin` scope; obeys conflicts. */
    function can_manage_tags(PaperInfo $prow) {
        return $this->rights($prow)->can_manage_tags();
    }

    /** @return bool */
    function is_primary_administrator(PaperInfo $prow) {
        // - Assigned administrator is primary
        // - Otherwise, track administrators are primary
        // - Otherwise, chairs are primary
        $rights = $this->rights($prow);
        if ($rights->primary_administrator === null) {
            $rights->primary_administrator = $rights->allow_admin()
                && ($prow->managerContactId
                    ? $prow->managerContactId === $this->contactXid
                    : !$this->privChair
                      || !$this->conf->check_paper_track_sensitivity($prow, Track::ADMIN)
                      || $this->conf->check_admin_tracks($prow, $this));
        }
        return $rights->primary_administrator;
    }

    /** @return bool */
    function act_pc(?PaperInfo $prow = null) {
        if ($prow) {
            return $this->rights($prow)->allow_pc();
        }
        return $this->isPC;
    }

    /** @return bool */
    function can_view_pc() {
        $this->check_rights_version();
        if ($this->_can_view_pc === null) {
            if ($this->is_manager() || $this->tracker_kiosk_state > 0) {
                $this->_can_view_pc = 2;
            } else if ($this->conf->opt("secretPC")) {
                $this->_can_view_pc = 0;
            } else if ($this->isPC) {
                $this->_can_view_pc = 2;
            } else {
                $this->_can_view_pc = $this->conf->opt("privatePC") ? 0 : 1;
            }
        }
        return $this->_can_view_pc > 0;
    }

    /** @return int */
    function viewable_roles_mask() {
        $this->can_view_pc();
        if ($this->_can_view_pc === 0) {
            return 0;
        } else if ($this->_can_view_pc === 1) {
            return Contact::ROLE_PC | Contact::ROLE_CHAIR;
        }
        return Contact::ROLE_ANYPC | Contact::ROLE_ADMIN | Contact::ROLE_CHAIR;
    }

    /** @return bool */
    function can_lookup_user() {
        if ($this->privChair) {
            return true;
        }
        $x = $this->conf->opt("allowLookupUser");
        return $x || ($x === null && $this->can_view_pc());
    }

    /** @return bool */
    function can_view_user_tags() {
        return $this->privChair
            || ($this->can_view_pc() && $this->_can_view_pc > 1);
    }

    /** @param string $tag
     * @return bool */
    function can_view_user_tag($tag) {
        return $this->can_view_user_tags()
            && $this->conf->tags()->censor(TagMap::CENSOR_VIEW, " {$tag}#0", $this, null) !== "";
    }

    /** @return bool */
    function security_locked() {
        $cdbu = $this->cdb_user();
        return ($this->cflags & self::CF_SECURITYLOCK) !== 0
            || ($cdbu && ($cdbu->cflags & self::CF_SECURITYLOCK) !== 0);
    }

    /** @return bool */
    function security_locked_here() {
        return ($this->cflags & self::CF_SECURITYLOCK) !== 0;
    }

    /** @return bool */
    function can_edit_any_password() {
        return $this->privChair
            && !$this->conf->external_login()
            && !$this->conf->contactdb()
            && !$this->conf->opt("chairHidePasswords");
    }

    /** @return bool */
    function can_edit_password(Contact $acct) {
        return !$acct->security_locked()
            && ((($this->_activated & self::ACTIVATED_TYPE_MASK) === self::ACTIVATED_YES /* activated, not actas, not token */
                 && $this->contactId > 0
                 && $this->contactId === $acct->contactId)
                || $this->can_edit_any_password());
    }

    /** @param ?MeetingTracker_Config $tracker_json
     * @return bool */
    function can_view_tracker($tracker_json = null) {
        if ($this->tracker_kiosk_state > 0) {
            // a kiosk sees trackers its creator could administer
            $creator = $this->capability("@kiosk_user");
            return $creator
                && $creator->can_view_tracker($tracker_json)
                && (!$tracker_json
                    || MeetingTracker_Permissionizer::check_admin_perm_list($creator, $tracker_json->admin_perm));
        }
        return ($this->privChair
                || ($this->isPC
                    && $this->check_xtrack("viewtracker")
                    && (($tracker_json->visibility ?? null) === null
                        || $this->has_permission($tracker_json->visibility))))
            && $this->scope_allows(TS::S_OTH_READ);
    }

    /** @return bool */
    function include_tracker_conflict($tracker_json = null) {
        if (!$this->isPC) {
            return false;
        }
        $perm = $this->conf->xtrack_permission("viewtracker");
        $vis = $tracker_json->visibility ?? null;
        return $perm === "+none"
            || $vis === "+none"
            || ($this->has_permission($perm) && $this->has_permission($vis));
    }

    /** @return bool */
    function is_author_view(PaperInfo $prow) {
        return $this->rights($prow)->is_author_view();
    }

    /** @return bool */
    function is_conflict_view(PaperInfo $prow) {
        return $this->rights($prow)->is_conflict_view();
    }

    /** @return bool */
    function act_author_view(PaperInfo $prow) {
        return $this->rights($prow)->act_author_view();
    }

    /** @return bool */
    function implies_author_view(PaperInfo $prow) {
        return !$this->is_actas_user()
            && $this->rights($prow)->act_author_view();
    }

    /** @param ?string $table
     * @param bool $only_if_complex
     * @return ?string
     * @see PaperContactInfo::is_author_view */
    function is_author_view_sql($table, $only_if_complex = false) {
        $m = [];
        if ($this->_capabilities !== null) {
            foreach ($this->author_view_capability_paper_ids() as $pid) {
                $m[] = "Paper.paperId=" . $pid;
            }
        }
        if (empty($m) && $this->contactId && $only_if_complex) {
            return null;
        }
        if ($this->contactId) {
            assert($table !== null);
            $m[] = "{$table}.conflictType>=" . CONFLICT_AUTHOR;
        }
        if (count($m) > 1) {
            return "(" . join(" or ", $m) . ")";
        }
        return empty($m) ? "false" : $m[0];
    }

    /** @param string $table
     * @param bool $include_capabilities
     * @return string */
    function act_reviewer_sql($table, $include_capabilities) {
        $m = [];
        if ($this->contactId > 0) {
            $m[] = "{$table}.contactId={$this->contactId}";
        }
        if (($rev_tokens = $this->review_tokens())) {
            $m[] = "{$table}.reviewToken in (" . join(",", $rev_tokens) . ")";
        }
        if ($this->_capabilities !== null && $include_capabilities) {
            foreach ($this->_capabilities as $k => $v) {
                if (str_starts_with($k, "@ra")
                    && $v
                    && ctype_digit(substr($k, 3)))
                    $m[] = "({$table}.paperId=" . substr($k, 3) . " and {$table}.contactId=" . $v . ")";
            }
        }
        if (empty($m)) {
            return "false";
        }
        $s = count($m) === 1 ? $m[0] : "(" . join(" or ", $m) . ")";
        $mask = $this->conf->ghost_review_flags();
        return "({$s} and ({$table}.rflags&{$mask})!=0)";
    }

    /** @param bool $allow_no_email
     * @return ?FailureReason
     * @deprecated */
    function perm_start_paper(PaperInfo $prow, $allow_no_email = false) {
        return $this->perm_edit_paper($prow);
    }

    /** @return bool
     *
     * Is this user allowed to edit any part of `$prow` as an author or
     * administrator, such as contacts? Checks `submeta:write` scope, and
     * `submeta:admin` scope for administrators who are not authors; ignores
     * deadlines and submission state. */
    function allow_edit_paper(PaperInfo $prow) {
        return $this->rights($prow)->allow_author_edit();
    }

    /** @return ?FailureReason */
    function perm_allow_edit_paper(PaperInfo $prow) {
        $rights = $this->rights($prow);
        if ($rights->allow_author_edit()) {
            return null;
        }
        return $this->perm_edit_paper_failure($prow, $rights, "w");
    }

    /** @return -1|0|1 */
    function edit_paper_state(PaperInfo $prow) {
        $rights = $this->rights($prow);
        if ($rights->can_manage()) {
            // managers cannot edit withdrawn papers or start papers if the
            // `paper:start` site lock is greater than 1
            if ($prow->timeWithdrawn > 0
                || ($prow->is_new()
                    && $this->conf->site_lock("paper:start") > 1)) {
                return -1;
            }
            return 1;
        }
        return $rights->allow_author_edit() ? $prow->author_edit_state() : -1;
    }

    /** @return bool */
    function can_edit_paper(PaperInfo $prow) {
        return $this->edit_paper_state($prow) > 0;
    }

    /** @return FailureReason */
    private function perm_edit_paper_failure(PaperInfo $prow, PaperContactInfo $rights, $kind) {
        $whyNot = $prow->failure_reason();
        $sr = $prow->submission_round();
        $whyNot["sclass"] = $sr->tag;
        if (!$rights->allow_author_edit()) {
            if (!$rights->scope_allows(TS::S_SUB_WRITE)) {
                $whyNot["scope"] = TS::S_SUB_WRITE;
                return $whyNot;
            } else if ($rights->allow_admin() && !$rights->allow_manage()) {
                $whyNot["scope"] = TS::S_SUB_ADMIN;
                return $whyNot;
            } else if ($prow->is_new()) {
                $whyNot["signin"] = "paper:start";
            } else if ($rights->allow_author_view()) {
                $whyNot["signin"] = "paper:edit";
            } else {
                $whyNot["author"] = true;
            }
        }
        if ($prow->timeWithdrawn > 0
            && strpos($kind, "w") === false) {
            $whyNot["withdrawn"] = true;
        }
        if ($prow->timeSubmitted > 0
            && strpos($kind, "f") !== false
            && $sr->freeze) {
            $whyNot["frozen"] = true;
        }
        if ($rights->allow_admin()) {
            $whyNot["override"] = true;
        }
        return $whyNot;
    }

    /** @return ?FailureReason */
    function perm_edit_paper(PaperInfo $prow) {
        if ($this->can_edit_paper($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        if ($prow->is_new()
            && ($sl = $this->conf->site_lock("paper:start")) > 0
            && ($sl > 1 || !$rights->allow_admin())) {
            return new FailureReason($this->conf, ["site_lock" => "paper:start"]);
        }
        $whyNot = $this->perm_edit_paper_failure($prow, $rights, "f");
        if ($whyNot["scope"]) {
            return $whyNot;
        }
        if ($prow->outcome_sign < 0
            && $rights->can_view_decision()) {
            $whyNot["frozen"] = true;
            return $whyNot;
        }
        $sr = $prow->submission_round();
        if ($prow->phase() === PaperInfo::PHASE_FINAL
            && $rights->can_view_decision()
            && !$sr->time_edit_final(true)) {
            $whyNot["deadline"] = "final_done";
            return $whyNot;
        }
        if ($prow->is_new() && !$sr->time_register(true)) {
            $whyNot["deadline"] = "sub_reg";
        } else if (!$sr->time_edit($prow->timeSubmitted > 0, true)) {
            if ($prow->timeSubmitted <= 0 || $sr->submit === $sr->resubmit) {
                $whyNot["deadline"] = "sub_sub";
            } else {
                $whyNot["deadline"] = "sub_resub";
            }
        }
        return $whyNot;
    }

    /** Like `perm_edit_paper`, but ignoring deadlines: paper state
     * (`edit_paper_state() < 0`) still blocks editing.
     * @return ?FailureReason */
    function perm_edit_paper_state(PaperInfo $prow) {
        if ($this->edit_paper_state($prow) >= 0) {
            return null;
        }
        return $this->perm_edit_paper($prow);
    }

    /** @return bool */
    function can_unsubmit_paper(PaperInfo $prow) {
        return $this->can_edit_paper($prow)
            && ($this->can_manage($prow)
                || $prow->submission_round()->time_unsubmit(true));
    }

    /** @return ?FailureReason */
    function perm_unsubmit_paper(PaperInfo $prow) {
        $whynot = $this->perm_edit_paper($prow);
        if (!$whynot && !$this->can_unsubmit_paper($prow)) {
            $rights = $this->rights($prow);
            $whynot = $this->perm_edit_paper_failure($prow, $rights, "");
            $whynot["noUnsubmit"] = true;
        }
        return $whynot;
    }

    /** @return bool */
    function can_finalize_paper(PaperInfo $prow) {
        $rights = $this->rights($prow);
        if (!$rights->allow_author_edit()
            || $prow->timeWithdrawn > 0) {
            return false;
        }
        $sr = $prow->submission_round();
        return (($prow->timeSubmitted <= 0 || !$sr->freeze)
                && $sr->time_submit(true))
            || $rights->can_manage();
    }

    /** @return ?FailureReason */
    function perm_finalize_paper(PaperInfo $prow) {
        if ($this->can_finalize_paper($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $this->perm_edit_paper_failure($prow, $rights, "f");
        $sr = $prow->submission_round();
        if (!$sr->time_submit(true)
            && !$rights->can_manage()) {
            $whyNot["deadline"] = "sub_sub";
            $whyNot["sclass"] = $sr->tag;
        }
        return $whyNot;
    }

    /** @return bool
     *
     * Withdrawing is hard to undo, so authors need `submeta:admin` scope. */
    function can_withdraw_paper(PaperInfo $prow, $display_only = false) {
        $rights = $this->rights($prow);
        if ($rights->can_manage()
            || $prow->timeWithdrawn > 0) {
            return true;
        }
        $sub_withdraw = $this->conf->setting("sub_withdraw") ?? 0;
        return $rights->allow_author_edit()
            && $rights->scope_allows(TS::S_SUB_ADMIN)
            && ($sub_withdraw !== -1
                || $prow->timeSubmitted == 0)
            && ($sub_withdraw !== 0
                || !$prow->has_author_seen_any_review())
            && ($sub_withdraw === 2
                || $prow->outcome_sign === 0
                || ($display_only && !$prow->can_author_view_decision()));
    }

    /** @return ?FailureReason */
    function perm_withdraw_paper(PaperInfo $prow, $display_only = false) {
        if ($this->can_withdraw_paper($prow, $display_only)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $this->perm_edit_paper_failure($prow, $rights, "");
        if ($rights->allow_author_edit()
            && !$rights->scope_allows(TS::S_SUB_ADMIN)) {
            $whyNot["scope"] = TS::S_SUB_ADMIN;
        } else if ($rights->allow_author_edit()
                   && !$rights->can_manage()) {
            $whyNot["permission"] = "paper:withdraw";
            $sub_withdraw = $this->conf->setting("sub_withdraw") ?? 0;
            if ($sub_withdraw === 0 && $prow->has_author_seen_any_review()) {
                $whyNot["reviewsSeen"] = true;
            } else if ($prow->outcome_sign !== 0) {
                $whyNot["decided"] = true;
            }
        }
        return $whyNot;
    }

    /** @return bool */
    function can_revive_paper(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return $rights->allow_author_edit()
            && $prow->timeWithdrawn > 0
            && ($rights->can_manage()
                || $prow->submission_round()->time_submit(true));
    }

    /** @return ?FailureReason */
    function perm_revive_paper(PaperInfo $prow) {
        if ($this->can_revive_paper($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $this->perm_edit_paper_failure($prow, $rights, "w");
        if ($whyNot["scope"]) {
            return $whyNot;
        }
        if ($prow->timeWithdrawn <= 0) {
            $whyNot["notWithdrawn"] = true;
        }
        if (!$rights->can_manage()
            && !$prow->submission_round()->time_submit(true)) {
            $whyNot["deadline"] = "sub_sub";
            $whyNot["sclass"] = $prow->submission_round()->tag;
        }
        return $whyNot;
    }

    /** @param bool $pdf
     * @return bool
     *
     * Does `can_view_paper($prow, $pdf)` hold for every `$prow`? */
    function can_view_all($pdf = false) {
        // see also Limit_SearchTerm, can_view_paper
        $f = $pdf ? Track::FM_VIEWPDF : Track::FM_VIEW;
        return $this->privChair
            && ($this->dangerous_track_mask() & $f) === 0;
    }

    /** @return bool */
    function can_view_missing_papers() {
        return $this->privChair
            || ($this->isPC && ($this->dangerous_track_mask() & Track::FM_VIEW) === 0);
    }

    /** @return bool */
    function can_view_some_incomplete() {
        return $this->privChair
            || ($this->isPC && $this->conf->can_pc_view_some_incomplete());
    }

    /** @return bool */
    function can_view_all_incomplete() {
        return $this->privChair
            || ($this->isPC && $this->conf->can_pc_view_all_incomplete());
    }

    /** @return FailureReason */
    function no_paper_whynot($pid) {
        $whynot = new FailureReason($this->conf, ["paperId" => $pid, "notFound" => true]);
        if ((stoi((string) $pid) ?? -1) < 0) {
            $whynot["invalidId"] = "paper";
        } else if ($this->can_view_missing_papers()) {
            $whynot["noPaper"] = true;
        } else {
            $whynot["permission"] = "paper:view";
            if ($this->is_empty()) {
                $whynot["signin"] = "paper";
            }
        }
        return $whynot;
    }

    /** @return bool */
    function can_view_paper(PaperInfo $prow, $pdf = false) {
        if ($this->_root_user
            || $this->rights($prow)->can_view($pdf)) {
            return true;
        }
        // remember if a user touches a hidden paper
        if (isset($this->hidden_papers[$prow->paperId])) {
            $this->hidden_papers[$prow->paperId] = true;
        }
        return false;
    }

    /** @param bool $pdf
     * @return bool */
    private function can_view_paper_unscoped(PaperInfo $prow, $pdf) {
        $overrides = $this->add_overrides(self::OVERRIDE_SCOPE);
        $view = $this->can_view_paper($prow, $pdf);
        $this->set_overrides($overrides);
        return $view;
    }

    /** @return ?FailureReason */
    function perm_view_paper(?PaperInfo $prow, $pdf = false, $pid = null) {
        if (!$prow) {
            return $this->no_paper_whynot($pid);
        } else if ($this->can_view_paper($prow, $pdf)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $prow->failure_reason();
        // blame the token's scope only if a wider scope would show the paper;
        // otherwise the answer would reveal that the paper exists
        $scope_bits = 0;
        if ($pdf
            && !$rights->scope_allows(TS::S_DOC_READ)
            && $this->can_view_paper_unscoped($prow, true)) {
            $scope_bits = TS::S_DOC_READ;
        } else if (!$rights->scope_allows(TS::S_SUB_READ)
                   && $this->can_view_paper_unscoped($prow, false)) {
            // even if the documents are hidden, the paper's scope is missing
            $scope_bits = TS::S_SUB_READ;
        }
        if ($scope_bits !== 0) {
            $whyNot["scope"] = $scope_bits;
            return $whyNot;
        }
        if ($pdf
            && $this->can_view_paper($prow)) {
            $whyNot["permission"] = "document:view";
        } else if ((!$rights->allow_author_view()
                    && $rights->review_status === 0
                    && !$rights->allow_pc_broad())
                   || !$this->can_view_missing_papers()
                   || $prow->timeSubmitted > 0) {
            if (!$this->can_view_missing_papers()) {
                $whyNot["notFound"] = true;
            }
            $whyNot["permission"] = "paper:view";
            if ($this->is_empty()) {
                $whyNot["signin"] = "paper";
            }
        } else if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else {
            assert($prow->timeSubmitted <= 0);
            $whyNot["notSubmitted"] = true;
        }
        return $whyNot;
    }

    /** @return bool */
    function can_view_pdf(PaperInfo $prow) {
        return $this->can_view_paper($prow, true);
    }

    /** @return ?FailureReason */
    function perm_view_pdf(PaperInfo $prow) {
        return $this->perm_view_paper($prow, true);
    }

    /** @return bool */
    function can_pc_view_paper_track(PaperInfo $prow) {
        assert($this->isPC);
        $rights = $this->rights($prow);
        return $rights->allow_admin()
            || ($rights->allow_pc_broad()
                && $this->conf->time_pc_view($prow, false)
                && (!$this->conf->check_track_view_sensitivity()
                    || $this->conf->check_tracks($prow, $this, Track::VIEW)));
    }

    /** @return bool */
    function can_view_document_history(PaperInfo $prow) {
        if ($this->privChair) {
            return true;
        }
        $rights = $this->rights($prow);
        return $rights->is_author()
            || $rights->is_admin();
    }

    /** @return bool */
    function needs_some_bulk_download_warning() {
        return !$this->privChair
            && $this->isPC
            && $this->conf->opt("pcWarnBulkDownload");
    }

    /** @return bool */
    function needs_bulk_download_warning(PaperInfo $prow) {
        if (!$this->needs_some_bulk_download_warning()) {
            return false;
        }
        $rights = $this->rights($prow);
        return !$rights->allow_admin()
            && $rights->allow_pc_broad()
            && $rights->review_status === 0
            && !$rights->allow_author_view()
            && ($prow->outcome_sign <= 0 || !$rights->can_view_decision())
            && $this->conf->time_pc_view($prow, true)
            && $this->conf->check_tracks($prow, $this, Track::VIEWPDF);
    }

    /** @return bool */
    function can_view_manager(?PaperInfo $prow = null) {
        if ($this->privChair) {
            return true;
        } else if (!$this->can_view_pc()) {
            // NB is_manager() can always view PC
            return false;
        } else if ($prow
                   ? $prow->managerContactId === $this->contactXid
                   : $this->is_manager()) {
            return true;
        } else if (!$prow) {
            return $this->is_reviewer()
                && !$this->conf->opt("hideManager");
        }
        $rights = $this->rights($prow);
        return $rights->allow_admin()
            || (($rights->allow_pc() || $rights->is_reviewer())
                && !$this->conf->opt("hideManager"));
    }

    /** @return bool */
    function can_view_lead(?PaperInfo $prow) {
        if (!$prow) {
            return $this->is_reviewer();
        }
        $rights = $this->rights($prow);
        return $rights->is_admin()
            || $prow->leadContactId === $this->contactXid
            || (($rights->allow_pc() || $rights->is_reviewer())
                && $this->can_view_review_identity($prow, null));
    }

    /** @return bool */
    function can_view_shepherd(?PaperInfo $prow) {
        // XXX Allow shepherd view when outcome == 0 && can_view_decision.
        // This is a mediocre choice, but people like to reuse the shepherd field
        // for other purposes, and I might hear complaints.
        if (!$prow) {
            return $this->is_reviewer()
                || (!$this->conf->setting("shepherd_hide")
                    && $this->can_view_some_decision());
        }
        $rights = $this->rights($prow);
        return $rights->is_admin()
            || $prow->shepherdContactId === $this->contactXid
            || ($this->conf->setting("shepherd_hide")
                ? ($rights->allow_pc() || $rights->is_reviewer())
                  && $this->can_view_review_identity($prow, null)
                : $rights->allow_pc()
                  || ($this->can_view_decision($prow)
                      && $this->can_view_submitted_review($prow)));
    }

    /** @param PaperInfo $prow
     * @param PaperContactInfo $ci
     * @return 0|1|2 */
    private function __view_authors_state($prow, $ci) {
        // 0: cannot see authors
        // 1: can see authors if forced
        // 2: can see authors
        $cif = $ci->ciflags;
        if (($cif & PCI::CIF_SET2) === 0) {
            assert(($cif & PCI::CIF_RECURSION) === 0);
            $ci->ciflags = $cif | PCI::CIF_RECURSION;
            $allow_admin = ($cif & PCI::CIF_ALLOW_ADMIN) !== 0;
            if ($this->_root_user
                || (($cif & PCI::CIF_ACT_AUTHOR_VIEW) !== 0
                    && !$allow_admin)) {
                // - root user can always see authors
                // - author can always see authors, unless also admin
                $cif |= PCI::CIF_PREFER_VIEW_AUTHORS;
            } else if (($cif & PCI::CIF_ALLOW_PC_BROAD) !== 0
                       || $ci->review_status > 0) {
                $bs = $prow->blindness_state($ci->review_status > PCI::CIRS_PROXIED);
                if ($bs === 0 && ($cif & PCI::CIF_CAN_VIEW_DECISION) !== 0) {
                    $bs = -1;
                }
                if ($bs < 0
                    && ($allow_admin
                        || $prow->timeSubmitted != 0
                        || (($cif & PCI::CIF_ALLOW_PC_BROAD) !== 0
                            && $prow->timeWithdrawn <= 0
                            && $prow->submission_round()->incomplete_viewable))) {
                    $cif |= PCI::CIF_PREFER_VIEW_AUTHORS;
                } else if ($allow_admin) {
                    $cif |= PCI::CIF_ALLOW_VIEW_AUTHORS;
                }
            }
            $ci->ciflags = $cif | PCI::CIF_SET2;
        }
        return ($ci->ciflags >> PCI::CIFSHIFT_VIEW_AUTHORS_STATE) & 3;
    }

    /* NB caller must check can_view_paper() */
    /** @return 0|1|2 */
    function view_authors_state(PaperInfo $prow) {
        return $this->__view_authors_state($prow, $this->rights($prow));
    }

    /** @return bool */
    function can_view_authors(PaperInfo $prow) {
        $vas = $this->view_authors_state($prow);
        return $vas === 2
            || ($vas === 1 && $this->is_override_conflict());
    }

    /** @return bool */
    function allow_view_authors(PaperInfo $prow) {
        return $this->view_authors_state($prow) !== 0;
    }

    /** @return bool */
    function can_view_some_authors() {
        return $this->is_manager()
            || $this->is_author()
            || ($this->is_reviewer()
                && $this->conf->time_some_reviewer_view_authors($this->isPC));
    }

    /** @return bool */
    function can_view_conflicts(PaperInfo $prow) {
        $rights = $this->rights($prow);
        if ($rights->allow_admin() || $rights->act_author_view()) {
            return true;
        }
        if (!$rights->allow_pc_broad() && !$rights->is_reviewer()) {
            return false;
        }
        $pccv = $this->conf->setting("sub_pcconfvis");
        return $pccv === 2
            || (!$pccv
                && ($this->can_view_authors($prow)
                    || ($this->conf->has_active_tracker()
                        && MeetingTracker::can_view_tracker_at($this, $prow))));
    }

    /** @return bool */
    function can_view_some_conflicts() {
        return $this->is_manager()
            || $this->is_author()
            || ($this->is_reviewer()
                && (($pccv = $this->conf->setting("sub_pcconfvis")) === 2
                    || (!$pccv
                        && ($this->can_view_some_authors()
                            || ($this->conf->has_active_tracker()
                                && MeetingTracker::can_view_some_tracker($this))))));
    }

    /** @param PaperOption $opt
     * @param 0|4 $override
     * @return 0|1|2 */
    function view_option_state(PaperInfo $prow, $opt, $override = 0) {
        if (!$this->can_view_paper($prow, $opt->has_document())
            || !$opt->test_exists($prow, (($override | $this->_overrides) & self::OVERRIDE_EDIT_CONDITIONS) !== 0)) {
            return 0;
        }
        $rights = $this->rights($prow);
        $oview = $opt->visibility();
        if ($opt->is_final() && !$rights->can_view_decision()) {
            return 0;
        } else if ($rights->allow_admin()) {
            if ($oview === PaperOption::VIS_AUTHOR) {
                return $this->__view_authors_state($prow, $rights);
            }
            return 2;
        } else if ($oview === PaperOption::VIS_SUB || $rights->act_author_view()) {
            return 2;
        } else if ($oview === PaperOption::VIS_AUTHOR) {
            return $this->__view_authors_state($prow, $rights);
        } else if ($oview === PaperOption::VIS_CONFLICT) {
            return $this->can_view_conflicts($prow) ? 2 : 0;
        } else if ($oview === PaperOption::VIS_REVIEW) {
            return $rights->review_status >= PCI::CIRS_PROXIED
                || $this->__can_view_submitted_review($prow, $rights) ? 2 : 0;
        }
        return 0;
    }

    /** @param PaperOption $opt
     * @param 0|4 $override
     * @return bool */
    function can_view_option(PaperInfo $prow, $opt, $override = 0) {
        $vos = $this->view_option_state($prow, $opt, $override);
        return $vos === 2
            || ($vos === 1 && $this->is_override_conflict());
    }

    /** @param PaperOption $opt
     * @return bool*/
    function allow_view_option(PaperInfo $prow, $opt) {
        return $this->view_option_state($prow, $opt) !== 0;
    }

    /** @param PaperOption $opt
     * @return ?FailureReason */
    function perm_view_option(PaperInfo $prow, $opt) {
        if ($this->can_view_option($prow, $opt)) {
            return null;
        } else if (($whyNot = $this->perm_view_paper($prow, $opt->has_document()))) {
            return $whyNot;
        }
        $whyNot = $prow->failure_reason();
        $rights = $this->rights($prow);
        $oview = $opt->visibility();
        if ($rights->act_author_view()) {
            $visproblem = false;
        } else if ($oview === PaperOption::VIS_AUTHOR
                   && !$this->can_view_authors($prow)) {
            $visproblem = true;
        } else if ($rights->allow_admin()) {
            $visproblem = false;
        } else {
            $visproblem = $oview === PaperOption::VIS_ADMIN
                || ($oview === PaperOption::VIS_REVIEW
                    && $rights->review_status < PCI::CIRS_PROXIED
                    && !$this->__can_view_submitted_review($prow, $rights));
        }
        if ($visproblem
            || ($opt->is_final() && !$rights->can_view_decision())
            || $opt->test_exists($prow)) {
            $whyNot["permission"] = "field:view";
            $whyNot["option"] = $opt;
        } else {
            $whyNot["optionNonexistent"] = true;
            $whyNot["option"] = $opt;
        }
        return $whyNot;
    }

    /** @return bool */
    function can_view_some_option(PaperOption $opt) {
        if (($opt->is_final() && !$this->can_view_some_standard_decision())
            || !$opt->test_can_exist()
            || !$this->scope_allows_some(TS::S_SUB_READ | ($opt->has_document() ? TS::S_DOC_READ : 0))) {
            return false;
        }
        $oview = $opt->visibility();
        return $oview === PaperOption::VIS_SUB
            || $this->privChair
            || $this->is_author()
            || ($oview === PaperOption::VIS_ADMIN && $this->is_manager())
            || ($oview === PaperOption::VIS_AUTHOR && $this->can_view_some_authors())
            || ($oview === PaperOption::VIS_CONFLICT && $this->can_view_some_conflicts())
            || ($oview === PaperOption::VIS_REVIEW && $this->is_reviewer());
    }

    /** @param PaperOption $opt
     * @return 0|1|2
     *
     * Can `$opt` be edited on `$prow` independent of deadlines?
     * Returns 0 (no), 1 (OVERRIDE_EDIT_CONDITIONS is on & option does not
     * currently exist, but edit conditions executed in the browser could make
     * it exist, after which it would be editable), or 2 (yes). */
    function edit_option_state(PaperInfo $prow, $opt) {
        if (!$this->scope_allows(TS::S_SUB_WRITE | ($opt->has_document() ? TS::S_DOC_WRITE : 0), $prow)) {
            return 0;
        }
        if ($opt->id === PaperOption::CONTACTSID) {
            return 2;
        }
        $override_ec = ($this->_overrides & self::OVERRIDE_EDIT_CONDITIONS) !== 0;
        if (!$opt->on_form()
            || !$opt->test_exists($prow, $override_ec)
            || ($opt->id > 0 && !$this->allow_view_option($prow, $opt))) {
            return 0;
        }
        if (!$this->can_manage($prow)
            && (!$opt->test_editable($prow)
                || ($opt->id === PaperOption::PCCONFID
                    /** @phan-suppress-next-line PhanUndeclaredMethod */
                    && !$opt->test_visible($prow)))) {
            return 0;
        }
        if ($prow->outcome > 0
            && $prow->viewable_phase($this) === PaperInfo::PHASE_FINAL) {
            if ($opt->id === 0) {
                return 0;
            }
        } else if ($opt->is_final()) {
            return 0;
        }
        if ($override_ec
            && !$opt->test_exists($prow)) {
            return $opt->exists_script_expression($prow) ? 1 : 0;
        }
        return 2;
    }

    /** @param PaperOption $opt
     * @return bool */
    function can_edit_option(PaperInfo $prow, $opt) {
        $eos = $this->edit_option_state($prow, $opt);
        return $eos === 2
            || ($eos === 1 && ($this->_overrides & self::OVERRIDE_EDIT_CONDITIONS) !== 0);
    }


    /** @return list<SubmissionRound> */
    function relevant_submission_rounds() {
        $srds = [];
        foreach ($this->conf->submission_round_list() as $srd) {
            if ($srd->relevant($this))
                $srds[] = $srd;
        }
        return $srds;
    }

    /** @return list<ResponseRound> */
    function relevant_response_rounds() {
        $rrds = [];
        foreach ($this->conf->response_round_list() as $rrd) {
            if ($rrd->relevant($this))
                $rrds[] = $rrd;
        }
        return $rrds;
    }


    /** @return bool */
    function is_my_review(?ReviewInfo $rrow) {
        return $rrow
            && ($rrow->contactId === $this->contactXid
                || ($this->_review_tokens
                    && $rrow->reviewToken !== 0
                    && in_array($rrow->reviewToken, $this->_review_tokens, true))
                || ($this->_capabilities !== null
                    && ($this->_capabilities["@ra{$rrow->paperId}"] ?? null) == $rrow->contactId));
    }

    /** Conflicted requesters can no longer edit their requested reviews.
     * @return bool */
    private function act_requester(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return !$rights->is_conflict_view()
            || $rights->is_reviewer()
            || $rights->allow_admin()
            || ($this->isPC && $prow->leadContactId === $this->contactXid);
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    function is_owned_review(PaperInfo $prow, $rbase) {
        return $rbase
            && $rbase->contactId > 0
            && ($rbase->contactId === $this->contactXid
                || ($this->_review_tokens
                    && $rbase->reviewToken !== 0
                    && in_array($rbase->reviewToken, $this->_review_tokens, true))
                || ($this->_capabilities !== null
                    && ($this->_capabilities["@ra{$rbase->paperId}"] ?? null) === $rbase->contactId)
                || ($rbase->requestedBy === $this->contactId
                    && $this->contactId > 0
                    && $rbase->reviewType === REVIEW_EXTERNAL
                    && $this->conf->ext_subreviews
                    && $this->act_requester($prow)));
    }

    /** @return FailureReason */
    function no_review_whynot(PaperInfo $prow, $r = null) {
        if (($fr = $this->perm_view_review($prow, null, null))) {
            return $fr;
        }
        $fr = (new FailureReason($this->conf, ["notFound" => true]))->set_prow($prow);
        if (is_string($r) && !$prow->parse_ordinal_id($r)) {
            $fr["invalidId"] = "review";
        } else if ($this->allow_admin($prow)) {
            $fr["reviewNonexistent"] = true;
        } else {
            $fr["permission"] = "review:view";
            if ($this->is_empty()) {
                $fr["signin"] = "review";
            }
        }
        return $fr;
    }

    /** Returns true if this review's existence is visible by this user.
     * Implied by can_view_review and can_view_review_identity, but does NOT
     * imply them -- a co-reviewer can sometimes see that a review exists even
     * if they can't see anything else about it. Does not imply
     * can_view_review_meta. For authors with no other rights,
     * can_view_review_assignment is the same as can_view_review.
     *
     * @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rrow
     * @return bool */
    function can_view_review_assignment(PaperInfo $prow, $rrow) {
        if ($rrow && $rrow->reviewType <= 0) {
            // ReviewRequestInfo or ReviewRefusalInfo
            return $this->can_view_review_identity($prow, $rrow);
        }
        $rights = $this->rights($prow);
        return $rights->scope_allows(TS::S_REV_READ)
            && ($rights->allow_admin()
                || ((!$rrow || !$rrow->is_ghost())
                    && ($rights->allow_pc()
                        || $rights->review_status > 0
                        || $this->can_view_review($prow, $rrow))));
    }

    /** @return bool */
    function can_view_some_review() {
        return $this->scope_allows_some(TS::S_REV_READ)
            && ($this->session_roles(self::ROLE_VIEW_SOME_REVIEW) !== 0
                || (($this->_overrides & self::OVERRIDE_AU_SEEREV) !== 0
                    && $this->is_author()));
    }

    /** @return bool */
    function can_view_some_review_field(ReviewField $f) {
        return $f->view_score > $this->permissive_view_score_bound();
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @param PaperContactInfo $rights
     * @return -1|0|1|3|4 */
    private function viewrev_setting(PaperInfo $prow, $rbase, $rights) {
        if ($rights->is_conflict_view()
            || (!$rights->allow_pc() && !$rights->is_reviewer())
            || !$this->conf->check_reviewer_tracks($prow, $this, Track::VIEWREV)
            || !$rights->scope_allows(TS::S_REV_READ)) {
            return -1;
        }
        $round = $rbase ? $rbase->reviewRound : "max";
        $s = $this->conf->round_setting($rights->allow_pc() ? "viewrev" : "viewrev_ext", $round) ?? 0;
        if ($s > 0
            && !$rights->is_reviewer()
            && !$this->conf->check_reviewer_tracks($prow, $this, Track::VIEWALLREV)) {
            $s = 0;
        }
        return $s;
    }

    /** @param -1|0|1|3|4 $vrs
     * @param PaperContactInfo $rights
     * @return bool */
    private function check_viewrev_setting($vrs, $rights) {
        return $vrs >= 0
            && ($rights->review_status > PCI::CIRS_UNSUBMITTED
                || ($vrs === Conf::VIEWREV_UNLESSANYINCOMPLETE && !$this->has_outstanding_review())
                || ($vrs === Conf::VIEWREV_UNLESSINCOMPLETE && $rights->review_status === 0)
                || $vrs === Conf::VIEWREV_ALWAYS);
    }

    /** @param PaperInfo $prow
     * @param PaperContactInfo $rights
     * @return bool */
    private function __can_view_submitted_review($prow, $rights) {
        // This should return the same thing as can_view_review($prow, null)
        if (($rights->ciflags & PCI::CIF_SET3) !== 0) {
            return ($rights->ciflags & PCI::CIF_CAN_VIEW_SUBMITTED_REVIEW) !== 0;
        }
        $rights->ciflags |= PCI::CIF_SET3;
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            return false;
        }
        // a review-accept link never sees reviews generally
        if ($rights->via_capability()) {
            return false;
        }
        if ($rights->is_admin()
            || $rights->reviewType === REVIEW_META
            || ($rights->act_author_view()
                ? $this->can_view_submitted_review_as_author($prow)
                : $this->check_viewrev_setting($this->viewrev_setting($prow, null, $rights), $rights))) {
            $rights->ciflags |= PCI::CIF_CAN_VIEW_SUBMITTED_REVIEW;
            return true;
        }
        return false;
    }

    function can_view_submitted_review(PaperInfo $prow) {
        return $this->__can_view_submitted_review($prow, $this->rights($prow));
    }

    function can_view_submitted_review_without_admin(PaperInfo $prow) {
        return $this->can_view_review($prow, null, null, self::CAN_VIEW_REVIEW_NO_ADMIN);
    }

    /** @return bool */
    private function can_view_submitted_review_as_author(PaperInfo $prow) {
        return $prow->can_author_view_submitted_review()
            || ($this->_overrides & self::OVERRIDE_AU_SEEREV) !== 0;
    }

    const CAN_VIEW_REVIEW_NO_ADMIN = 1;

    /** @param ?ReviewInfo $rrow
     * @param ?int $viewscore
     * @param int $flags
     * @return bool
     * 
     * Can this user view review $rrow, possibly at a specific viewscore? If
     * $rrow is null, then return true if this user would be able to view a
     * submitted review, should one exist. */
    function can_view_review(PaperInfo $prow, $rrow, $viewscore = null,
                             $flags = 0) {
        // See also can_view_submitted_review
        assert(!$rrow || $prow->paperId == $rrow->paperId);
        $viewscore = $viewscore ?? VIEWSCORE_AUTHOR;
        $rights = $this->rights($prow);
        // cannot view if not scoped
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            return false;
        }
        // can always view if administrator
        if ($rights->is_admin()
            && ($flags & self::CAN_VIEW_REVIEW_NO_ADMIN) === 0) {
            return true;
        }
        // cannot view ghost reviews unless admin
        if ($rrow && $rrow->is_ghost()) {
            return false;
        }
        // a review-accept link grants access to its own review only
        if ($rights->via_capability()) {
            return $rrow
                && $this->is_owned_review($prow, $rrow)
                && $viewscore >= VIEWSCORE_REVIEWERONLY;
        }
        // can view if is metareviewer, own review
        if ($rights->reviewType === REVIEW_META
            || ($rrow
                && $this->is_owned_review($prow, $rrow)
                && $viewscore >= VIEWSCORE_REVIEWERONLY)) {
            return true;
        }
        // otherwise, cannot view draft reviews
        if ($rrow && $rrow->reviewStatus < ReviewInfo::RS_COMPLETED) {
            return false;
        }
        // otherwise, check author rights
        // See also PaperInfo::can_view_review_identity_of.
        if ($rrow) {
            $viewscore = min($viewscore, $rrow->view_score());
        }
        if ($rights->act_author_view()) {
            return ($viewscore >= VIEWSCORE_AUTHOR
                    || ($viewscore >= VIEWSCORE_AUTHORDEC
                        && $prow->outcome_sign !== 0
                        && $rights->can_view_decision()))
                && $this->can_view_submitted_review_as_author($prow);
        }
        // otherwise, check reviewer rights
        return $viewscore >= ($rights->allow_pc() ? VIEWSCORE_PC : VIEWSCORE_REVIEWER)
            && $this->check_viewrev_setting($this->viewrev_setting($prow, $rrow, $rights), $rights);
    }

    /** @param ?ReviewInfo $rrow
     * @param ?int $viewscore
     * @return ?FailureReason */
    function perm_view_review(PaperInfo $prow, $rrow, $viewscore = null) {
        if ($this->can_view_review($prow, $rrow, $viewscore)) {
            return null;
        }
        if ($rrow && !$this->can_view_review_assignment($prow, $rrow)) {
            // The caller may not even learn this review exists.
            // If they can't view *any* reviews, return why; otherwise
            // return a generic message.
            return $this->no_review_whynot($prow);
        }
        $rrowSubmitted = !$rrow || $rrow->reviewStatus >= ReviewInfo::RS_COMPLETED;
        $rights = $this->rights($prow);
        $whyNot = $prow->failure_reason();
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            $whyNot["scope"] = "review:read";
        }
        if ($rights->allow_pc()
            ? !$this->conf->check_tracks($prow, $this, Track::VIEWREV)
            : !$rights->act_author_view() && $rights->review_status == 0) {
            $whyNot["permission"] = "review:view";
            if ($this->is_empty()) {
                $whyNot["signin"] = "review";
            }
        } else if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else if ($prow->timeSubmitted <= 0) {
            $whyNot["notSubmitted"] = true;
        } else if ($rights->act_author_view()
                   && !$rrowSubmitted) {
            $whyNot["permission"] = "review:view";
        } else if ($rights->act_author_view()) {
            $whyNot["deadline"] = "au_seerev";
        } else if ($rights->is_conflict_view()) {
            $whyNot["conflict"] = true;
        } else if ($rights->reviewType === REVIEW_EXTERNAL
                   && $this->viewrev_setting($prow, $rrow, $rights) < 0) {
            $whyNot["externalReviewer"] = true;
        } else if (!$rrowSubmitted) {
            $whyNot["reviewNotSubmitted"] = true;
        } else if ($rights->allow_pc()
                   && $this->viewrev_setting($prow, $rrow, $rights) == Conf::VIEWREV_UNLESSANYINCOMPLETE
                   && $this->has_outstanding_review()) {
            $whyNot["reviewsOutstanding"] = true;
        } else if (!$this->conf->time_review_open()) {
            $whyNot["deadline"] = "rev_open";
        } else {
            $whyNot["reviewNotComplete"] = true;
        }
        if ($rights->allow_admin()) {
            $whyNot["forceShow"] = true;
        }
        return $whyNot;
    }

    /** @return bool */
    function can_view_blank_review_form(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return $rights->scope_allows(TS::S_REV_READ)
            && ($rights->is_admin() || $this->pc_assignable($prow));
    }

    /** @return ?FailureReason */
    function perm_view_blank_review_form(PaperInfo $prow) {
        if ($this->can_view_blank_review_form($prow)) {
            return null;
        }
        $whyNot = $prow->failure_reason();
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            $whyNot["scope"] = "review:read";
        }
        if (!$rights->is_admin()) {
            $whyNot["reviewNotAssigned"] = true;
            if ($rights->allow_admin()) {
                $whyNot["forceShow"] = true;
            }
        }
        return $whyNot;
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @param PaperContactInfo $rights
     * @return bool */
    private function seerevid_setting(PaperInfo $prow, $rbase, $rights) {
        if ((!$rights->allow_pc() && !$rights->is_reviewer())
            || !$this->conf->check_reviewer_tracks($prow, $this, Track::VIEWREVID)) {
            return false;
        }
        $round = $rbase ? $rbase->reviewRound : "max";
        $rs = null;
        if ($rbase && $rbase->reviewType === REVIEW_META) {
            $rs = $this->conf->round_setting("viewmetarevid", $round);
        }
        $rs = $rs ?? $this->conf->round_setting($rights->allow_pc() ? "viewrevid" : "viewrevid_ext", $round) ?? 0;
        if ($rs < 0) {
            return false;
        }
        return $rights->review_status > PCI::CIRS_UNSUBMITTED
            || $rs === Conf::VIEWREV_ALWAYS
            || ($rs === Conf::VIEWREV_IFASSIGNED
                && $rights->is_reviewer()
                && !$rights->self_assigned()
                && $rights->review_status > 0);
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    function can_view_review_identity(PaperInfo $prow, $rbase = null) {
        $rights = $this->rights($prow);
        // See also PaperInfo::can_view_review_identity_of.
        // See also ReviewerFexpr.
        // See also can_view_comment_identity.
        // Implies can_view_review_assignment.

        // Note that the blindness of reviews (the `rev_blind` setting)
        // ONLY affects blindness to authors: review identity visibility
        // among reviewers is constrained by other settings and by tracks.
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            return false;
        }
        if ($rights->is_admin()) {
            return true;
        }
        if ($rbase && $rbase->is_ghost()) {
            return false;
        }
        // a review-accept link reveals only its own review's identity
        if ($rights->via_capability()) {
            return $rbase && $this->is_owned_review($prow, $rbase);
        }
        if (($rights->reviewType === REVIEW_META
             && $this->conf->check_tracks($prow, $this, Track::VIEWREVID))
            || ($rbase
                && $rbase->requestedBy == $this->contactId
                && $rights->allow_pc())
            || ($rbase
                && $this->is_owned_review($prow, $rbase))
            || ($rights->act_author_view()
                && (!$rbase || $rbase->reviewType > 0)
                && !$this->conf->is_review_blind(!$rbase || (bool) $rbase->reviewBlind)
                && $this->can_view_review($prow, $rbase))
            || ($rbase
                && $rbase->reviewType > 0
                && ($rbase->rflags & ReviewInfo::RF_BOT) !== 0
                && $this->can_view_review($prow, $rbase))) {
            return true;
        }
        return $this->seerevid_setting($prow, $rbase, $rights);
    }

    /** @return bool */
    function can_view_some_review_identity() {
        return $this->scope_allows_some(TS::S_REV_READ)
            && ($this->session_roles(self::ROLE_VIEW_SOME_REVIEW_ID) !== 0
                || (($this->_overrides & self::OVERRIDE_AU_SEEREV) !== 0
                    && $this->is_author()
                    && !$this->conf->is_review_blind(null)));
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    function can_view_review_meta(PaperInfo $prow, $rbase = null) {
        $rights = $this->rights($prow);
        return $rights->scope_allows(TS::S_REV_READ)
            && ($rights->is_admin()
                || $rights->allow_pc()
                || $rights->is_reviewer());
    }

    /** @return bool */
    function can_view_review_time(PaperInfo $prow, ?ReviewInfo $rrow = null) {
        $rights = $this->rights($prow);
        return !$rights->act_author_view()
            || ($rrow
                && $rrow->reviewAuthorSeen
                && $rrow->reviewAuthorSeen <= $rrow->reviewAuthorModified);
    }

    /** @param null|ReviewInfo|ReviewRequestInfo|ReviewRefusalInfo $rbase
     * @return bool */
    function can_view_review_requester(PaperInfo $prow, $rbase = null) {
        $rights = $this->rights($prow);
        return $rights->is_admin()
            || ($rbase && $rbase->requestedBy == $this->contactId && $rights->allow_pc())
            || ($rbase && $this->is_owned_review($prow, $rbase))
            || ($rights->allow_pc() && $this->can_view_review_identity($prow, $rbase));
    }

    /** @return bool */
    function can_request_review(PaperInfo $prow, $round, $check_time) {
        $rights = $this->rights($prow);
        return $rights->scope_allows(TS::S_REV_ADMIN)
            && ($rights->allow_admin()
                || ($this->contactId > 0 /* not a capability user */
                    && (($rights->reviewType >= REVIEW_PC
                         && !$rights->via_capability())
                        || ($this->isPC
                            && $prow->leadContactId === $this->contactXid))
                    && ($this->conf->setting("extrev_chairreq") ?? 0) >= 0)
                    && ($round === null
                        || $round === $this->conf->assignment_round(true)
                        || ($rights->reviewType >= REVIEW_PC
                            && !$rights->via_capability()
                            && $round === $rights->reviewRound)))
            && (!$check_time
                || $rights->is_admin()
                || $this->conf->time_review($round, false, true));
    }

    /** @return ?FailureReason */
    function perm_request_review(PaperInfo $prow, $round, $check_time) {
        if ($this->can_request_review($prow, $round, $check_time)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $prow->failure_reason(["reviewRound" => $round]);
        $eknown = false;
        if (!$rights->allow_admin()) {
            if ($this->contactId <= 0
                || (($rights->reviewType < REVIEW_PC
                     || $rights->via_capability())
                    && (!$this->isPC
                        || $prow->leadContactId !== $this->contactXid))
                || ($this->conf->setting("extrev_chairreq") ?? 0) < 0) {
                $whyNot["permission"] = "review:request";
                $eknown = true;
            } else if ($round !== null
                       && $round !== $this->conf->assignment_round(true)
                       && ($rights->reviewType < REVIEW_PC
                           || $rights->via_capability()
                           || $round !== $rights->reviewRound)) {
                $whyNot["wrongReviewRound"] = true;
                $eknown = true;
            }
        }
        if (!$eknown) {
            $whyNot["deadline"] = "extrev_chairreq";
            if ($rights->allow_admin()) {
                $whyNot["override"] = true;
            }
        }
        return $whyNot;
    }

    /** @return bool */
    function can_review_any() {
        return $this->isPC
            && $this->conf->allow_self_assignment()
            && $this->conf->time_review(null, true, true)
            && $this->conf->check_any_tracks($this, Track::ASSREV)
            && $this->conf->check_any_tracks($this, Track::SELFASSREV);
    }

    /** @return bool */
    function pc_track_assignable(PaperInfo $prow) {
        return $this->is_pc_member()
            && $this->conf->check_tracks($prow, $this, Track::ASSREV);
    }

    /** @return bool */
    function pc_assignable(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return $this->is_pc_member()
            && ($rights->is_reviewer()
                || ($rights->unconflicted()
                    && $this->conf->check_tracks($prow, $this, Track::ASSREV)));
    }

    const VIEWPREF_NONE = 0;        // can't see any preferences
    const VIEWPREF_OWN = 1;         // can see own preference
    const VIEWPREF_AGG = 2;         // can see an aggregate of all preferences
    const VIEWPREF_ALLOW_ALL = 3;   // allowed to see individual preferences
    const VIEWPREF_ALL = 4;         // can see individual preferences

    /** Return an integer representing which kinds of preference this user
     * can view.
     *
     * Note that view_preference_state($prow) might be positive (specifically,
     * VIEWPREF_OWN) even if !can_view_paper($prow). This is intentional:
     * during preference editing a preference might be entered concurrently
     * with a withdrawal; errors would be distracting.
     * @return 0|1|2|3|4 */
    function view_preference_state(?PaperInfo $prow) {
        if (!$this->isPC) {
            return 0;
        } else if (!$prow) {
            if (!$this->scope_allows_some(TS::S_PREF_READ)) {
                return self::VIEWPREF_NONE;
            }
            return $this->is_manager() ? self::VIEWPREF_ALL : self::VIEWPREF_OWN;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_PREF_READ)) {
            return 0;
        } else if ($rights->is_admin()) {
            return self::VIEWPREF_ALL;
        } else if ($rights->allow_admin()) {
            return self::VIEWPREF_ALLOW_ALL;
        } else if ($rights->allow_pc()
                   && $rights->can_view(false)
                   && $this->can_view_pc()) {
            return self::VIEWPREF_AGG;
        }
        return self::VIEWPREF_OWN;
    }

    /** @return bool */
    function can_view_own_preference(?PaperInfo $prow = null) {
        return $this->view_preference_state($prow) >= self::VIEWPREF_OWN;
    }

    /** @return bool */
    function allow_view_preference(?PaperInfo $prow = null) {
        return $this->view_preference_state($prow) >= self::VIEWPREF_ALLOW_ALL;
    }

    /** @return bool */
    function can_view_preference(?PaperInfo $prow = null, $aggregate = false) {
        return $this->view_preference_state($prow) >= ($aggregate ? self::VIEWPREF_AGG : self::VIEWPREF_ALL);
    }

    /** @return bool */
    function can_edit_preference_for(?PaperInfo $prow, Contact $user) {
        if (!$user->isPC) {
            return false;
        }
        if (!$prow) {
            return ($user->contactId === $this->contactId
                    && $this->conf->allow_pc_edit_preference()
                    && $this->scope_allows_some(TS::S_PREF_WRITE))
                || ($this->is_manager()
                    && $this->scope_allows_some(TS::S_PREF_ADMIN));
        }
        $rights = $this->rights($prow);
        if ($user->contactId === $this->contactId
            && $this->conf->allow_pc_edit_preference()
            && $rights->scope_allows(TS::S_PREF_WRITE)) {
            // Allow editing if can view the paper OR (1) appears to have
            // recently been visible and (2) no track restriction.
            if ($rights->allow_pc_broad()) {
                return true;
            }
            $pc_seeall = $this->conf->setting("pc_seeall") > 0;
            if ((($prow->timeWithdrawn + 86400 >= Conf::$now
                  && ($prow->timeSubmitted !== 0 || $pc_seeall))
                 || ($prow->timeSubmitted === 0
                     && $prow->timeWithdrawn === 0
                     && $pc_seeall
                     && $prow->submission_round()->submit + 86400 >= Conf::$now))
                && $this->conf->check_tracks($prow, $this, Track::VIEW)) {
                return true;
            }
        }
        return $rights->can_manage_preferences();
    }

    /** @return bool */
    function can_edit_some_review(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return $rights->can_manage_reviews()
            || (($rights->is_reviewer()
                 ? $this->conf->time_review($rights->reviewRound, $rights->reviewType, true)
                 : $rights->allow_pc()
                   && $this->conf->allow_self_assignment()
                   && $this->conf->check_tracks($prow, $this, Track::ASSREV)
                   && $this->conf->check_tracks($prow, $this, Track::SELFASSREV)
                   && $this->conf->time_review(null, true, true))
                && $rights->scope_allows(TS::S_REV_WRITE));
    }

    /** @return ?FailureReason */
    function perm_edit_some_review(PaperInfo $prow) {
        if ($this->can_edit_some_review($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        // The "reviewNotAssigned" and "deadline" failure reasons are special.
        // If either is set, the system will still allow review form download.
        $whyNot = $prow->failure_reason();
        if (!$rights->scope_allows(TS::S_REV_WRITE)) {
            $whyNot["scope"] = "review:write";
        }
        if ($rights->allow_admin() && !$rights->is_admin()) {
            $whyNot["conflict"] = true;
            $whyNot["forceShow"] = true;
        } else if ($rights->conflicted()) {
            $whyNot["conflict"] = true;
        } else if (!$rights->allow_pc() && !$rights->is_reviewer()) {
            $whyNot["permission"] = "review:edit";
        } else if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else if ($prow->timeSubmitted <= 0) {
            $whyNot["notSubmitted"] = true;
        } else if (!$rights->is_reviewer()
                   && $this->conf->time_review(null, true, true)) {
            $whyNot["reviewNotAssigned"] = true;
        } else {
            $whyNot["deadline"] = $rights->allow_pc() ? "pcrev_hard" : "extrev_hard";
        }
        return $whyNot;
    }

    /** @param ?int $round
     * @return bool */
    function can_create_review(PaperInfo $prow, Contact $reviewer, $round = null) {
        $rights = $this->rights($prow);
        if ($rights->can_manage_reviews()) {
            return !$reviewer->isPC
                || $reviewer->allow_admin($prow)
                || $reviewer->pc_track_assignable($prow);
        }
        return $reviewer->contactId === $this->contactId
            && !$rights->is_reviewer()
            && $this->pc_assignable($prow)
            && $this->conf->check_tracks($prow, $this, Track::SELFASSREV)
            && $this->conf->allow_self_assignment()
            && ($round === null || $round === $this->conf->assignment_round(false))
            && $this->conf->time_review($round, $rights->allow_pc(), true)
            && $rights->scope_allows(TS::S_REV_WRITE);
    }

    /** @param ?int $round
     * @return ?FailureReason */
    function perm_create_review(PaperInfo $prow, Contact $reviewer, $round = null) {
        if ($this->can_create_review($prow, $reviewer, $round)) {
            return null;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_REV_WRITE)) {
            return $this->scope_failure_reason($prow, TS::S_REV_WRITE,
                fn () => $this->perm_create_review($prow, $reviewer, $round),
                ["reviewRound" => $round]);
        }
        $whyNot = $prow->failure_reason(["reviewRound" => $round]);
        if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else if ($prow->timeSubmitted <= 0) {
            $whyNot["notSubmitted"] = true;
        }
        if ($rights->can_manage_reviews()) {
            if ($reviewer->isPC
                && !$reviewer->pc_track_assignable($prow)) {
                $whyNot["unacceptableReviewer"] = true;
            } else {
                if ($prow->timeSubmitted > 0
                    && !$this->conf->time_review($round, $reviewer->isPC, true)) {
                    $whyNot["deadline"] = $reviewer->isPC ? "pcrev_hard" : "extrev_hard";
                }
                if ($prow->timeSubmitted <= 0 || isset($whyNot["deadline"])) {
                    $whyNot["override"] = true;
                }
            }
        } else if ($rights->allow_admin()) {
            $whyNot["conflict"] = true;
            $whyNot["forceShow"] = true;
        } else {
            if ($reviewer->contactId !== $this->contactId) {
                $whyNot["differentReviewer"] = true;
            } else if ($rights->is_reviewer()) {
                $whyNot["alreadyReviewed"] = true;
            } else if ($round !== null && $round !== $this->conf->assignment_round(false)) {
                $whyNot["wrongReviewRound"] = true;
            } else {
                $whyNot["permission"] = "review:edit";
                if (!$this->conf->allow_self_assignment()
                    || !$this->conf->check_tracks($prow, $this, Track::SELFASSREV)) {
                    $whyNot["reviewNotAssigned"] = true;
                }
                if ($rights->conflicted()) {
                    $whyNot["conflict"] = true;
                }
            }
        }
        return $whyNot;
    }

    const EDIT_REVIEW_SUBMIT = 1;

    /** @param 0|1 $erflags
     * @return bool */
    function can_edit_review(PaperInfo $prow, ReviewInfo $rrow, $erflags = 0) {
        if (($erflags & self::EDIT_REVIEW_SUBMIT) !== 0
            && !$this->can_clickthrough("review", $prow)) {
            return false;
        }
        $rights = $this->rights($prow);
        return $rights->can_manage_reviews()
            || ($this->is_owned_review($prow, $rrow)
                && !$rrow->is_ghost()
                && $this->conf->time_review($rrow->reviewRound, $rrow->reviewType, true)
                && $rights->scope_allows(TS::S_REV_WRITE));
    }

    /** @param 0|1 $erflags
     * @return ?FailureReason */
    function perm_edit_review(PaperInfo $prow, ReviewInfo $rrow, $erflags = 0) {
        if ($this->can_edit_review($prow, $rrow, $erflags)) {
            return null;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_REV_WRITE)) {
            return $this->scope_failure_reason($prow, TS::S_REV_WRITE,
                fn () => $this->perm_edit_review($prow, $rrow, $erflags));
        }
        $whyNot = $prow->failure_reason();
        if (!$this->can_clickthrough("review", $prow)
            && ($erflags & self::EDIT_REVIEW_SUBMIT) !== 0
            && $this->can_edit_review($prow, $rrow, $erflags & ~self::EDIT_REVIEW_SUBMIT)) {
            $whyNot["clickthrough"] = true;
        } else if (!$rights->can_manage_reviews()
                   && !$this->is_owned_review($prow, $rrow)) {
            $whyNot["differentReviewer"] = true;
        } else if (!$this->conf->time_review($rrow->reviewRound, $rrow->reviewType, true)) {
            $whyNot["deadline"] = $rrow->reviewType >= REVIEW_PC ? "pcrev_hard" : "extrev_hard";
            $whyNot["reviewRound"] = $rrow->reviewRound;
            if ($rights->allow_admin()) {
                $whyNot["override"] = true;
            }
        }
        return $whyNot;
    }

    /** @return bool */
    function can_approve_review(PaperInfo $prow, ReviewInfo $rrow) {
        $rights = $this->rights($prow);
        return $rrow->subject_to_approval()
            && $rrow->reviewStatus >= ReviewInfo::RS_DRAFTED
            && ($rights->can_manage_reviews()
                || ($this->isPC
                    && $prow->timeSubmitted > 0
                    && $rrow->requestedBy === $this->contactXid
                    && $this->act_requester($prow)
                    && $this->conf->time_review(null, true, true)
                    && $rights->scope_allows(TS::S_REV_WRITE)));
    }

    /** @return bool */
    function can_clickthrough($ctype, ?PaperInfo $prow = null) {
        if ($this->privChair || !$this->conf->opt("clickthrough_{$ctype}"))  {
            return true;
        }
        $csha1 = sha1($this->conf->_i5("clickthrough_{$ctype}"));
        $data = $this->data("clickthrough");
        return ($data && ($data->$csha1 ?? null))
            || ($prow
                && $ctype === "review"
                && $this->_capabilities !== null
                && ($user = $this->reviewer_capability_user($prow->paperId))
                && $user->contactId !== $this->contactId
                && $user->can_clickthrough($ctype, $prow));
    }

    /** @return bool */
    function can_view_review_ratings(PaperInfo $prow, ?ReviewInfo $rrow = null, $override_self = false) {
        $rs = $this->conf->review_ratings();
        if ($rs < 0
            || !$this->can_view_review($prow, $rrow)) {
            return false;
        }
        $rights = $this->rights($prow);
        if ((!$rights->allow_pc()
             && !$rights->is_reviewer())
            || !$rights->scope_allows(TS::S_REACT_READ)) {
            return false;
        }
        if (!$rrow
            || $override_self
            || !$this->is_my_review($rrow)
            || $this->is_admin($prow)) {
            return true;
        }
        $rrv = $this->conf->review_ratings_visible();
        if ($rrv != 0) {
            return $rrv > 0;
        }
        if ($this->conf->setting("viewrev") === Conf::VIEWREV_ALWAYS
            || $rrow->has_multiple_ratings()) {
            return true;
        }
        // Do not show rating counts if rater identity is unambiguous.
        // See also Home_Page::unusable_ratings.
        $nsubraters = 0;
        foreach ($prow->all_reviews() as $rrow) {
            if ($rrow->reviewType === REVIEW_META) {
                return true;
            }
            if ($rrow->reviewNeedsSubmit === 0
                && $rrow->contactId !== $this->contactId
                && ($rs > 0 || $rrow->reviewType > REVIEW_EXTERNAL)) {
                ++$nsubraters;
            }
        }
        return $nsubraters >= 2;
    }

    /** @return bool */
    function can_view_some_review_ratings() {
        return $this->conf->review_ratings() >= 0
            && $this->is_reviewer()
            && $this->scope_allows_some(TS::S_REV_READ);
    }


    /** @param ?CommentInfo $crow
     * @return bool */
    function is_my_comment(PaperInfo $prow, $crow) {
        if ($crow->contactId === $this->contactXid
            || (!$this->contactId
                && $this->capability("@ra{$prow->paperId}") == $crow->contactId)) {
            return true;
        }
        if ($this->_review_tokens) {
            foreach ($prow->reviews_by_user($crow->contactId) as $rrow) {
                if ($rrow->reviewToken !== 0
                    && in_array($rrow->reviewToken, $this->_review_tokens, true))
                    return true;
            }
        }
        return false;
    }

    /** @return int */
    private function new_comment_topics(PaperInfo $prow, PaperContactInfo $rights) {
        $time = $this->conf->setting("cmt_always") > 0
            || $this->conf->time_review_open();
        if (!$rights->scope_allows(TS::S_CMT_WRITE)
            || (!$time
                && !$rights->can_manage_comments())
            || ($prow->outcome_sign < 0
                && $rights->is_author()
                && $rights->can_view_decision()
                && !$rights->can_manage())) {
            return 0;
        }
        $ctype = 0;
        if ($rights->can_manage_comments()
            || (($prow->timeSubmitted > 0
                 || $rights->review_status > 0)
                && ($rights->is_admin()
                    || $rights->is_reviewer()
                    || $prow->leadContactId === $this->contactXid
                    || $prow->shepherdContactId === $this->contactXid))) {
            // administrator, assigned reviewer, lead, shepherd:
            // can comment on paper and on reviews
            $ctype |= CommentInfo::CT_TOPIC_PAPER | CommentInfo::CT_TOPIC_REVIEW;
            if ($rights->can_view_decision()) {
                $ctype |= CommentInfo::CT_TOPIC_DECISION;
            }
        } else if ($prow->timeSubmitted > 0
                   && $rights->allow_pc()
                   && $this->conf->check_tracks($prow, $this, Track::COMMENT)
                   && ($this->conf->setting("cmt_revid")
                       || $this->can_view_review_identity($prow, null))) {
            // nonconflicted PC member: can comment on paper, maybe reviews
            $ctype |= CommentInfo::CT_TOPIC_PAPER;
            if ($this->__can_view_submitted_review($prow, $rights)) {
                $ctype |= CommentInfo::CT_TOPIC_REVIEW;
            }
            if ($rights->can_view_decision()) {
                $ctype |= CommentInfo::CT_TOPIC_DECISION;
            }
        } else if ($rights->is_author()
                   && ($cas = $this->conf->setting("cmt_author")) > 0) {
            // author: maybe can exchange and/or initiate comments
            if ($cas > 1) {
                $ctype |= CommentInfo::CT_TOPIC_PAPER;
                if ($this->can_view_submitted_review_as_author($prow)) {
                    $ctype |= CommentInfo::CT_TOPIC_REVIEW;
                }
                if ($rights->can_view_decision()) {
                    $ctype |= CommentInfo::CT_TOPIC_DECISION;
                }
            } else {
                foreach ($prow->all_comment_skeletons() as $crow) {
                    $vct = CommentInfo::fix_type_topic($crow->commentType);
                    if (($vct & ~$ctype & CommentInfo::CTM_TOPIC) !== 0
                        && ($vct & (CommentInfo::CTM_VIS | CommentInfo::CTM_BYAUTHOR)) === CommentInfo::CTVIS_AUTHOR
                        && $this->can_view_comment($prow, $crow)) {
                        $ctype |= $vct & CommentInfo::CTM_TOPIC;
                    }
                }
            }
        }
        if ($time && $ctype !== 0) {
            $ctype |= CommentInfo::CT_SUBMIT;
        }
        return $ctype;
    }

    /** @return int */
    function new_comment_flags(PaperInfo $prow) {
        $rights = $this->rights($prow);
        $ctype = $this->new_comment_topics($prow, $rights);
        if ($ctype === 0) {
            return $ctype;
        }
        if ($rights->is_admin()) {
            $ctype |= CommentInfo::CT_BYADMINISTRATOR;
        }
        if ($prow->has_author($this)) {
            return $ctype | CommentInfo::CT_BYAUTHOR;
        }
        $reviewer = $this->contactId > 0 ? $this : $this->reviewer_capability_user($prow->paperId);
        if ($reviewer) {
            if ($prow->shepherdContactId > 0
                && $prow->shepherdContactId === $reviewer->contactId) {
                $ctype |= CommentInfo::CT_BYSHEPHERD;
            } else if ($prow->review_type($reviewer) === REVIEW_META) {
                $ctype |= CommentInfo::CT_BYMETAREVIEWER;
            }
        }
        return $ctype;
    }

    /** Return true if `$canfunc`, which is false, would be true with
     * `comment:admin` scope.
     * @param callable():bool $canfunc
     * @return bool */
    private function needs_comment_admin_scope(PaperContactInfo $rights, $canfunc) {
        if (!$rights->allow_admin()
            || $rights->scope_allows(TS::S_CMT_ADMIN)) {
            return false;
        }
        $overrides = $this->add_overrides(self::OVERRIDE_SCOPE);
        $can = $canfunc();
        $this->set_overrides($overrides);
        return $can;
    }

    /** @param ?int $newctype
     * @return bool */
    function can_edit_comment(PaperInfo $prow, CommentInfo $crow, $newctype = null) {
        if (($crow->commentType & CommentInfo::CT_RESPONSE) !== 0) {
            return $this->can_edit_response($prow, $crow);
        }
        $rights = $this->rights($prow);
        if ($crow->commentId !== 0
            && !$rights->allow_manage_comments()
            && !$this->is_my_comment($prow, $crow)
            && (!$rights->is_author()
                || ($crow->commentType & CommentInfo::CT_BYAUTHOR) === 0)) {
            // cannot edit someone else's comment
            return false;
        }
        if ($crow->commentId !== 0
            && ($crow->commentType & CommentInfo::CT_FROZEN) !== 0
            && !$rights->can_manage_comments()) {
            // cannot edit frozen comment
            return false;
        }
        $ctmask = $this->new_comment_topics($prow, $rights);
        if ($ctmask === 0) {
            // commenting is closed to this user
            return false;
        }
        // otherwise, allow (1) editing an existing comment without changing
        // its type, or (2) creating a comment with the new type
        $newctype = CommentInfo::fix_type_topic($newctype ?? $crow->commentType);
        return ($crow->commentId !== 0 && $crow->has_topic($newctype))
            || ($ctmask & $newctype & CommentInfo::CTM_TOPIC) !== 0;
    }

    /** @param ?int $newctype
     * @return ?FailureReason */
    function perm_edit_comment(PaperInfo $prow, CommentInfo $crow, $newctype = null) {
        if (($crow->commentType & CommentInfo::CT_RESPONSE) !== 0) {
            return $this->perm_edit_response($prow, $crow);
        } else if ($this->can_edit_comment($prow, $crow, $newctype)) {
            return null;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_CMT_WRITE)) {
            return $this->scope_failure_reason($prow, TS::S_CMT_WRITE,
                fn () => $this->perm_edit_comment($prow, $crow, $newctype));
        } else if ($this->needs_comment_admin_scope($rights,
                       fn () => $this->can_edit_comment($prow, $crow, $newctype))) {
            return $prow->failure_reason(["scope" => TS::S_CMT_ADMIN]);
        }
        $whyNot = $prow->failure_reason();
        if ($crow->commentId !== 0
            && !$rights->allow_manage_comments()
            && !$this->is_my_comment($prow, $crow)
            && (!$rights->is_author()
                || ($crow->commentType & CommentInfo::CT_BYAUTHOR) === 0)) {
            $whyNot["differentReviewer"] = true;
            $whyNot["commentId"] = $crow->commentId;
        } else if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else if ($prow->timeSubmitted <= 0) {
            $whyNot["notSubmitted"] = true;
        } else if ($this->new_comment_topics($prow, $rights) === 0) {
            $whyNot["permission"] = "comment:edit";
            if ($rights->allow_manage() && !$rights->can_manage()) {
                $whyNot["override"] = true;
            }
        } else {
            if ($rights->conflicted()) {
                $whyNot["conflict"] = true;
            } else {
                $whyNot["deadline"] = ($rights->allow_pc() ? "pcrev_hard" : "extrev_hard");
            }
            if ($rights->allow_admin() && $rights->conflicted()) {
                $whyNot["forceShow"] = true;
            }
            if ($rights->allow_admin() && isset($whyNot["deadline"])) {
                $whyNot["override"] = true;
            }
        }
        return $whyNot;
    }

    /** @return bool */
    function can_edit_response(PaperInfo $prow, CommentInfo $crow) {
        if ($prow->timeSubmitted <= 0
            || ($crow->commentType & CommentInfo::CT_RESPONSE) === 0
            || !($rrd = $prow->conf->response_round_by_id($crow->commentRound))) {
            return false;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_CMT_WRITE)) {
            return false;
        }
        return ($rights->can_manage_comments()
                || ($rights->is_author()
                    && $rrd->time_allowed(true)
                    && ($crow->commentType & CommentInfo::CT_FROZEN) === 0))
            && $rrd->test_condition($prow);
    }

    /** @return ?FailureReason */
    function perm_edit_response(PaperInfo $prow, CommentInfo $crow) {
        if ($this->can_edit_response($prow, $crow)) {
            return null;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_CMT_WRITE)) {
            return $this->scope_failure_reason($prow, TS::S_CMT_WRITE,
                fn () => $this->perm_edit_response($prow, $crow));
        } else if ($this->needs_comment_admin_scope($rights,
                       fn () => $this->can_edit_response($prow, $crow))) {
            return $prow->failure_reason(["scope" => TS::S_CMT_ADMIN]);
        }
        $whyNot = $prow->failure_reason();
        if (!$rights->allow_admin()
            && !$rights->is_author()) {
            $whyNot["permission"] = "response:edit";
        } else if ($prow->timeWithdrawn > 0) {
            $whyNot["withdrawn"] = true;
        } else if ($prow->timeSubmitted <= 0) {
            $whyNot["notSubmitted"] = true;
        } else {
            $rrd = $prow->conf->response_round_by_id($crow->commentRound);
            if (!($crow->commentType & CommentInfo::CT_RESPONSE)
                || !$rrd
                || !$rrd->test_condition($prow)) {
                $whyNot["responseNonexistent"] = true;
            } else {
                $whyNot["deadline"] = "response";
                $whyNot["commentRound"] = $crow->commentRound;
                if ($rights->allow_admin()
                    && $rights->conflicted()) {
                    $whyNot["forceShow"] = true;
                }
                if ($rights->allow_admin()) {
                    $whyNot["override"] = true;
                }
            }
        }
        return $whyNot;
    }

    /** @return ?ResponseRound */
    function preferred_response_round(PaperInfo $prow) {
        $rights = $this->rights($prow);
        if ($rights->is_author()) {
            foreach ($prow->conf->response_round_list() as $rrd) {
                if ($rrd->time_allowed(true))
                    return $rrd;
            }
        }
        return null;
    }

    /** @return bool */
    function can_view_comment(PaperInfo $prow, CommentInfo $crow, $textless = false) {
        $ctype = $crow->commentType;
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_CMT_READ)) {
            return false;
        }
        if ($this->is_my_comment($prow, $crow)
            || $rights->is_admin()) {
            return true;
        }
        if ($rights->act_author_view()
            && (($ctype & CommentInfo::CTM_BYAUTHOR) !== 0
                || ($ctype >= CommentInfo::CTVIS_AUTHOR
                    && ($ctype & CommentInfo::CT_DRAFT) === 0
                    && (($ctype & CommentInfo::CT_TOPIC_PAPER) !== 0
                        || (($ctype & CommentInfo::CT_TOPIC_DECISION) !== 0
                            ? $rights->can_view_decision()
                            : $this->can_view_submitted_review_as_author($prow)))))) {
            return true;
        }
        if (!$rights->is_conflict_view()
            && $ctype >= ($rights->allow_pc() ? CommentInfo::CTVIS_PCONLY : CommentInfo::CTVIS_REVIEWER)
            && (($ctype & CommentInfo::CT_DRAFT) === 0
                || ($textless && ($ctype & CommentInfo::CT_RESPONSE) !== 0))
            && ($ctype >= CommentInfo::CTVIS_AUTHOR
                || $this->conf->setting("cmt_revid")
                || $this->can_view_comment_identity($prow, $crow))
            && (($ctype & CommentInfo::CT_TOPIC_PAPER) !== 0
                || (($ctype & CommentInfo::CT_TOPIC_DECISION) !== 0
                    ? $rights->can_view_decision()
                    : $this->__can_view_submitted_review($prow, $rights)))) {
            return true;
        }
        return false;
    }

    /** @return bool */
    function can_view_comment_content(PaperInfo $prow, CommentInfo $crow) {
        // assume can_view_comment is true
        if (($crow->commentType & (CommentInfo::CT_RESPONSE | CommentInfo::CT_DRAFT)) !== (CommentInfo::CT_RESPONSE | CommentInfo::CT_DRAFT)) {
            return true;
        }
        $rights = $this->rights($prow);
        return $rights->is_admin() || $rights->act_author_view();
    }

    /** @return bool */
    function can_view_new_comment_ignore_conflict(PaperInfo $prow) {
        // Goal: Return true if this user is part of the comment mention
        // completion for a new comment on $prow.
        // Problem: If authors are hidden, should we mention this user or not?
        $rights = $this->rights($prow);
        return $rights->is_admin() || $rights->allow_pc();
    }

    /** Requires the caller to check can_view_comment first.
     *
     * @return bool */
    function can_view_comment_identity(PaperInfo $prow, CommentInfo $crow) {
        $ctype = $crow->commentType;
        if (($ctype & CommentInfo::CTM_BYAUTHOR) !== 0) {
            return $this->can_view_authors($prow);
        }
        if ($crow->contactId === $this->contactId
            || (($ctype & CommentInfo::CT_BYSHEPHERD) !== 0
                && $this->can_view_shepherd($prow)
                && ($prow->shepherdContactId === $crow->contactId
                    || !$this->conf->setting("shepherd_hide")))
            || (($ctype & CommentInfo::CT_BYADMINISTRATOR) !== 0
                && $this->can_view_manager($prow))) {
            return true;
        }
        $rights = $this->rights($prow);
        // a review-accept link reveals only its own comment's identity
        if ($rights->via_capability()) {
            return $this->is_my_comment($prow, $crow);
        }
        if ($rights->is_admin()
            || ($rights->reviewType === REVIEW_META
                && $this->conf->check_tracks($prow, $this, Track::VIEWREVID))
            || ($rights->act_author_view()
                && !$this->conf->is_review_blind(($ctype & CommentInfo::CT_BLIND) !== 0))) {
            return true;
        }
        return $this->seerevid_setting($prow, $prow->review_by_user($crow->contactId), $rights);
    }

    /** @return bool */
    function can_view_comment_time(PaperInfo $prow, CommentInfo $crow) {
        return $this->can_view_comment_identity($prow, $crow);
    }

    /** @return bool */
    function can_view_comment_tags(PaperInfo $prow, CommentInfo $crow) {
        $rights = $this->rights($prow);
        return $rights->allow_pc() || $rights->review_status > 0;
    }

    /** @return bool */
    function can_view_some_draft_response() {
        return $this->is_manager() || $this->is_author();
    }


    /** @return bool */
    function can_view_decision(PaperInfo $prow) {
        $rights = $this->rights($prow);
        return $rights->can_view_decision();
    }

    /** @return bool */
    function can_view_all_decision() {
        return $this->allow_admin_all()
            || ($this->isPC
                && $this->conf->setting("seedec") === Conf::SEEDEC_REV
                && $this->conf->time_all_author_view_decision());
    }

    /** @return bool */
    function can_view_some_decision() {
        return $this->can_view_some_standard_decision()
            || ($this->conf->decision_set()->has_desk_reject()
                && ($this->isPC
                    || $this->is_author()
                    || ($this->is_reviewer()
                        && ($this->conf->setting("viewrev_ext") ?? 0) >= 0)));
    }

    /** @return bool
     * Return true iff this user can view some decision that’s not "undecided"
     * or a desk rejection. */
    function can_view_some_standard_decision() {
        if ($this->is_manager()) {
            return true;
        } else if ($this->conf->time_some_author_view_decision()) {
            return $this->isPC
                || $this->is_author()
                || ($this->is_reviewer()
                    && ($this->conf->setting("viewrev_ext") ?? 0) >= 0);
        } else if ($this->is_reviewer()) {
            return $this->conf->setting("seedec") > 0
                && ($this->conf->setting("viewrev_ext") ?? 0) >= 0;
        }
        return false;
    }

    /** @return bool */
    function can_set_decision(PaperInfo $prow) {
        return $this->can_manage($prow);
    }

    /** @return bool */
    function can_set_some_decision() {
        return $this->is_manager();
    }

    /** @return bool */
    function can_view_named_formula(NamedFormula $nf) {
        if ($this->is_root_user()) {
            return $nf->createdBy <= 0;
        }
        return $nf->createdBy === $this->contactId
            || $this->privChair
            || $nf->realize($this)->viewable();
    }

    /** @param object $sj
     * @param bool $allow_other_user
     * @return bool */
    function can_view_named_search($sj, $allow_other_user) {
        if ($this->privChair && $allow_other_user) {
            return true;
        } else if (!$this->isPC) {
            return false;
        }
        $twiddle = strpos($sj->name, "~");
        return $twiddle === false
            || intval($sj->name) === $this->contactId
            || ($this->privChair && $twiddle === 0);
    }

    /** @return bool */
    function can_edit_named_formula(?NamedFormula $formula = null) {
        if (!$formula || $formula->createdBy === $this->contactXid) {
            return $this->isPC || $this->privChair;
        }
        // chairs share global formulas; changing a PC member’s formula
        // requires `other:admin`
        return $this->privChair
            && ($formula->is_global()
                || $this->scope_allows(TS::S_OTH_ADMIN));
    }

    // A review field is visible only if its view_score > view_score_bound.
    /** @return int */
    function view_score_bound(PaperInfo $prow, ReviewInfo $rrow) {
        // Returns the maximum view_score for an invisible review
        // field. Values are:
        //   VIEWSCORE_ADMINONLY     admin can view
        //   VIEWSCORE_REVIEWERONLY  ... and review author can view
        //   VIEWSCORE_PC            ... and any PC can view
        //   VIEWSCORE_REVIEWER      ... and external reviewers can view
        //   VIEWSCORE_AUTHORDEC     ... and authors can view when decisions visible
        //   VIEWSCORE_AUTHOR        ... and authors can view
        // So returning -3 means all scores are visible.
        // Deadlines are not considered.
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_REV_READ)) {
            return VIEWSCORE_EMPTYBOUND;
        } else if ($rights->is_admin()) {
            return VIEWSCORE_ADMINONLY - 1;
        } else if ($this->is_owned_review($prow, $rrow)) {
            return VIEWSCORE_REVIEWERONLY - 1;
        } else if (!$this->can_view_review($prow, $rrow)) {
            return VIEWSCORE_EMPTYBOUND;
        } else if ($rights->act_author_view()
                   && $prow->outcome !== 0
                   && $rights->can_view_decision()) {
            return VIEWSCORE_AUTHORDEC - 1;
        } else if ($rights->act_author_view()) {
            return VIEWSCORE_AUTHOR - 1;
        } else if ($rights->allow_pc()) {
            return VIEWSCORE_PC - 1;
        }
        return VIEWSCORE_REVIEWER - 1;
    }

    /** @return int */
    function permissive_view_score_bound($as_author = false) {
        if (!$as_author && $this->is_manager()) {
            return VIEWSCORE_ADMINONLY - 1;
        } else if (!$as_author && $this->is_reviewer()) {
            return VIEWSCORE_REVIEWERONLY - 1;
        } else if (($as_author || $this->is_author())
                   && ($this->conf->_au_seerev
                       || $this->conf->any_response_open
                       || ($this->_overrides & self::OVERRIDE_AU_SEEREV) !== 0)) {
            if ($this->can_view_some_decision()) {
                return VIEWSCORE_AUTHORDEC - 1;
            }
            return VIEWSCORE_AUTHOR - 1;
        }
        return VIEWSCORE_EMPTYBOUND;
    }


    // Tag permissions

    /** @param ?PaperInfo $prow
     * @return int */
    function tag_perm_flags(?PaperInfo $prow) {
        if (!$this->isPC) {
            return 0;
        } else if ($this->_overrides & self::OVERRIDE_TAG_CHECKS) {
            return TagInfo::TFM_PERM;
        } else if (!$prow) {
            if (!$this->scope_allows_some(TS::S_TAG_READ)) {
                return 0;
            } else if ($this->privChair) {
                return TagInfo::TFM_PERM_CHAIR;
            } else if ($this->is_manager()) {
                return TagInfo::TFM_PERM_ADMIN;
            } else if ($this->conf->check_any_required_tracks($this, Track::HIDDENTAG)) {
                return TagInfo::TF_HIDDEN | TagInfo::TF_PC_PUBLIC | TagInfo::TF_PC;
            }
            return TagInfo::TF_PC_PUBLIC | TagInfo::TF_PC;
        }
        $rights = $this->rights($prow);
        if ($rights->tag_perm_bits !== null) {
            return $rights->tag_perm_bits;
        }
        if (!$rights->scope_allows(TS::S_TAG_READ)) {
            $fl = 0;
        } else if ($rights->is_admin()) {
            $fl = $this->privChair ? TagInfo::TFM_PERM_CHAIR : TagInfo::TFM_PERM_ADMIN;
        } else if (!$rights->allow_pc_broad()) {
            $fl = $this->privChair ? TagInfo::TFM_ADMIN_PUBLIC : 0;
        } else {
            $fl = TagInfo::TF_PC_PUBLIC;
            if ($this->privChair) {
                $fl |= TagInfo::TFM_ADMIN_PUBLIC;
            } else if ($rights->allow_admin()) {
                $fl |= TagInfo::TF_ADMIN_PUBLIC;
            }
            if ($rights->allow_pc()) {
                $fl |= TagInfo::TF_PC;
                if ($this->conf->check_required_tracks($prow, $this, Track::HIDDENTAG)) {
                    $fl |= TagInfo::TF_HIDDEN;
                }
            }
        }
        $rights->tag_perm_bits = $fl;
        return $fl;
    }

    /** @return bool */
    function can_view_tags(?PaperInfo $prow = null) {
        return ($this->tag_perm_flags($prow) & $this->conf->tags()->flags) !== 0;
    }

    /** @return ?FailureReason */
    function perm_view_tags(PaperInfo $prow) {
        if ($this->can_view_tags($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $prow->failure_reason();
        if (!$this->isPC
            || $rights->scope_allows(TS::S_TAG_READ)) {
            $whyNot["permission"] = "tag:view";
        } else {
            $whyNot["scope"] = TS::S_TAG_READ;
        }
        return $whyNot;
    }

    /** @return bool */
    function can_view_most_tags(?PaperInfo $prow = null) {
        return ($this->tag_perm_flags($prow) & TagInfo::TF_PC) !== 0;
    }

    /** @return bool */
    function can_view_hidden_tags(?PaperInfo $prow = null) {
        return ($this->tag_perm_flags($prow) & TagInfo::TF_HIDDEN) !== 0;
    }

    /** @param string $tag
     * @return bool
     * @deprecated */
    function can_view_some_tag($tag) {
        return $this->can_view_tag_somewhere($tag);
    }

    /** @param string $tag
     * @return bool */
    function can_view_tag_somewhere($tag) {
        return ($this->tag_perm_flags(null) & $this->conf->tags()->perm_flags($tag, $this->contactId)) !== 0;
    }

    /** @param string $tag
     * @return bool */
    function can_view_tag(?PaperInfo $prow, $tag) {
        return ($this->tag_perm_flags($prow) & $this->conf->tags()->perm_flags($tag, $this->contactId)) !== 0;
    }

    /** @param string $tag
     * @return bool */
    function can_view_peruser_tag(?PaperInfo $prow, $tag) {
        if ($prow) {
            return $this->can_view_tag($prow, ($this->contactId + 1) . "~{$tag}");
        }
        return $this->isPC
            && $this->scope_allows_some(TS::S_TAG_READ)
            && ($this->is_manager()
                || $this->conf->tags()->is_public_peruser($tag));
    }

    /** @return bool */
    function can_view_some_peruser_tag() {
        return $this->isPC
            && $this->scope_allows_some(TS::S_TAG_READ)
            && ($this->is_manager()
                || $this->conf->tags()->has(TagInfo::TF_PUBLIC_PERUSER));
    }

    /** Return the tag edit permission bits for this user.
     *
     * With `tag:write`, a user can edit the tags they can see, including
     * hidden and chair-only tags. Editing read-only tags, other users’
     * private tags, tags on submissions the PC cannot yet see, or site-wide
     * tags on conflicted submissions requires `tag:admin`.
     * @param ?PaperInfo $prow
     * @return int */
    function tag_edit_flags(?PaperInfo $prow) {
        if (!$this->isPC) {
            return 0;
        } else if (($this->_overrides & self::OVERRIDE_TAG_CHECKS) !== 0
                   || $this->_root_user) {
            return TagInfo::TFM_PERM_EDIT | TagInfo::TFM_EDIT_RESTRICT;
        } else if (!$prow) {
            if (!$this->scope_allows_some(TS::S_TAG_WRITE)) {
                return 0;
            }
            $fl = $this->tag_perm_flags(null) & TagInfo::TFM_PERM_EDIT;
            if (!$this->scope_allows_some(TS::S_TAG_ADMIN)) {
                $fl &= TagInfo::TFM_AUDIENCE_EDIT;
            } else if ($this->privChair) {
                $fl |= TagInfo::TFM_READONLY;
            } else if ($this->is_manager()) {
                $fl |= TagInfo::TF_READONLY;
            }
            return $fl;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_TAG_WRITE)) {
            return 0;
        }
        $fl = $this->tag_perm_flags($prow) & TagInfo::TFM_PERM_EDIT;
        if (!$rights->scope_allows(TS::S_TAG_ADMIN)) {
            $fl &= TagInfo::TFM_AUDIENCE_EDIT;
        } else if ($this->privChair) {
            $fl |= TagInfo::TFM_READONLY;
            if (!$rights->is_admin()) {
                $fl &= ~TagInfo::TF_OTHER_PRIVATE;
            }
        } else if ($rights->is_admin()) {
            $fl |= TagInfo::TF_READONLY;
        } else {
            $fl &= ~TagInfo::TF_OTHER_PRIVATE;
        }
        if (($fl & TagInfo::TFM_ADMIN_PUBLIC) === 0
            && !$this->conf->time_pc_view($prow, false)) {
            $fl = 0;
        }
        return $fl;
    }

    /** @return bool */
    function can_edit_some_tag(?PaperInfo $prow = null) {
        return ($this->tag_edit_flags($prow)
                & $this->conf->tags()->flags
                & TagInfo::TFM_PERM_EDIT) !== 0;
    }

    /** @return ?FailureReason */
    function perm_edit_some_tag(PaperInfo $prow) {
        if ($this->can_edit_some_tag($prow)) {
            return null;
        }
        $rights = $this->rights($prow);
        if (!$rights->scope_allows(TS::S_TAG_WRITE)) {
            return $this->scope_failure_reason($prow, TS::S_TAG_WRITE,
                fn () => $this->perm_edit_some_tag($prow));
        }
        $whyNot = $prow->failure_reason();
        if (!$this->isPC) {
            $whyNot["permission"] = "tag:edit";
        } else if ($rights->conflicted()) {
            $whyNot["conflict"] = true;
        } else if ($prow->timeWithdrawn > 0)  {
            $whyNot["withdrawn"] = true;
        } else {
            $whyNot["notSubmitted"] = true;
        }
        if ($rights->allow_admin()) {
            $whyNot["forceShow"] = true;
        }
        return $whyNot;
    }

    /** @return bool */
    function can_edit_most_tags(?PaperInfo $prow = null) {
        return ($this->tag_edit_flags($prow) & TagInfo::TF_PC) !== 0;
    }

    /** @param string $tag
     * @return bool */
    function can_edit_tag_somewhere($tag) {
        assert(!!$tag);
        $ufl = $this->tag_edit_flags(null);
        $tfl = $this->conf->tags()->edit_flags($tag, $this->contactId, 0);
        return ($tfl & $ufl & TagInfo::TFM_PERM_EDIT) !== 0
            && ($tfl & ~$ufl & TagInfo::TFM_EDIT_RESTRICT) === 0;
    }

    /** @param string $tag
     * @param null|int|float $previndex
     * @param null|int|float $index
     * @return bool */
    function can_edit_tag(PaperInfo $prow, $tag, $previndex, $index) {
        $ufl = $this->tag_edit_flags($prow);
        $tfl = $this->conf->tags()->edit_flags($tag, $this->contactId, $index);
        return ($tfl & $ufl & TagInfo::TFM_PERM_EDIT) !== 0
            && ($tfl & ~$ufl & TagInfo::TFM_EDIT_RESTRICT) === 0;
    }

    /** @param string $tag
     * @return ?FailureReason */
    function perm_edit_tag(PaperInfo $prow, $tag, $previndex, $index) {
        if ($this->can_edit_tag($prow, $tag, $previndex, $index)) {
            return null;
        }
        $rights = $this->rights($prow);
        $whyNot = $prow->failure_reason();
        $whyNot["tag"] = $tag;
        if (!$this->isPC) {
            $whyNot["permission"] = "tag:edit";
        } else if (!$rights->scope_allows(TS::S_TAG_WRITE)) {
            $whyNot["scope"] = TS::S_TAG_WRITE;
        } else if ($rights->conflicted()) {
            $whyNot["conflict"] = true;
            if ($rights->allow_admin()) {
                $whyNot["forceShow"] = true;
            }
        } else if (!$this->conf->time_pc_view($prow, false)
                   && ($this->tag_edit_flags($prow) & TagInfo::TFM_ADMIN_PUBLIC) === 0) {
            if ($prow->timeWithdrawn > 0) {
                $whyNot["withdrawn"] = true;
            } else {
                $whyNot["notSubmitted"] = true;
            }
        } else {
            $tfl = $this->conf->tags()->edit_flags($tag, $this->contactId, $index);
            $twiddle = strpos($tag, "~");
            if (($tfl & TagInfo::TF_AUTOMATIC) !== 0) {
                $t = $this->conf->tags()->find($tag);
                if ($t && $t->is(TagInfo::TFM_VOTES)) {
                    $whyNot["voteTag"] = true;
                } else {
                    $whyNot["autosearchTag"] = true;
                }
            } else if (($tfl & TagInfo::TF_ALLOTMENT) !== 0) {
                $whyNot["voteTagNegative"] = true;
            } else if (($this->privChair || $rights->allow_admin())
                       && !$rights->scope_allows(TS::S_TAG_ADMIN)) {
                $whyNot["scope"] = TS::S_TAG_ADMIN;
            } else if ($twiddle > 0 && intval($tag) !== $this->contactId) {
                $whyNot["otherTwiddleTag"] = true;
            } else {
                $whyNot["chairTag"] = true;
            }
        }
        return $whyNot;
    }

    /** @param string $tag
     * @return bool
     *
     * Annotations apply to every submission, so editing them requires
     * `tag:write` scope that is not limited to some submissions. */
    function can_edit_tag_anno($tag) {
        if (!$this->scope_allows(TS::S_TAG_WRITE)) {
            return false;
        }
        $ufl = $this->tag_edit_flags(null);
        if (!$this->privChair) {
            $ufl &= ~TagInfo::TF_OTHER_PRIVATE;
        }
        $tfl = $this->conf->tags()->edit_flags($tag, $this->contactId, 0);
        // automatic values do not prevent editing annotations
        return ($tfl & $ufl & TagInfo::TFM_PERM_EDIT) !== 0
            && ($tfl & ~$ufl & TagInfo::TFM_EDIT_RESTRICT & ~TagInfo::TF_AUTOMATIC) === 0;
    }


    /** @return non-empty-list<AuthorMatcher> */
    function aucollab_matchers() {
        if ($this->_aucollab_matchers === null) {
            $this->_aucollab_matchers = [
                AuthorMatcher::make_user($this, Author::STATUS_AUTHOR)
            ];
            foreach ($this->collaborator_generator() as $m) {
                $this->_aucollab_matchers[] = $m;
            }
        }
        return $this->_aucollab_matchers;
    }

    /** Return a prefilter for `aucollab_matchers`: text that some matcher
     * matches also matches this. Too many collaborators to merge into one
     * pattern yields a prefilter that matches everything.
     * @return TextPregexes */
    function aucollab_general_pregexes() {
        if ($this->_aucollab_general_pregexes === null) {
            $preg = TextPregexes::make_empty();
            foreach ($this->aucollab_matchers() as $matcher) {
                $preg->merge_any($matcher->general_pregexes());
            }
            if (!$preg->compiles()) {
                $preg = new TextPregexes("", "");
            }
            $this->_aucollab_general_pregexes = $preg;
        }
        return $this->_aucollab_general_pregexes;
    }

    /** @return AuthorMatcher */
    function full_matcher() {
        return ($this->aucollab_matchers())[0];
    }


    // following / email notifications

    /** @param int $topic
     * @return int
     *
     * `$topic` is a comment type, or -1 for paper-level events that concern
     * every reviewer with a live assignment (including external reviewers who
     * have not yet accepted). */
    function review_watch(PaperInfo $prow, $topic) {
        // use explicit watch if set
        $w = $prow->watch($this);
        if (($w & self::WATCH_REVIEW_EXPLICIT) !== 0) {
            return $w;
        }
        // otherwise, adjust default watch
        $w = $this->defaultWatch & self::WATCH_REVIEW_ANY;
        // if not administrator, remove MANAGED bit
        if (($w & self::WATCH_REVIEW_MANAGED) !== 0
            && !$this->is_primary_administrator($prow)) {
            $w &= ~self::WATCH_REVIEW_MANAGED;
        }
        // if not author, reviewer, or commenter, remove REVIEW bit
        // (external reviewers must first accept their review, unless $topic < 0)
        if (($w & self::WATCH_REVIEW) !== 0
            && !$prow->has_author($this)
            && !$prow->has_active_reviewer($this, $topic >= 0)
            && !$prow->has_commenter($this)) {
            $w &= ~self::WATCH_REVIEW;
        }
        // if administrator AND reviewer, but viewing submitted reviews would
        // require administrator privilege, remove REVIEW bit
        if (($w & self::WATCH_REVIEW) !== 0
            && ($topic & CommentInfo::CTM_TOPIC_NONREVIEW) === 0
            && $this->is_admin($prow)
            && $prow->has_reviewer($this)
            && !$this->can_view_submitted_review_without_admin($prow)) {
            $w &= ~self::WATCH_REVIEW;
        }
        return $w;
    }

    /** @param int $topic
     * @return bool */
    function following_reviews(PaperInfo $prow, $topic) {
        return ($this->review_watch($prow, $topic) & self::WATCH_REVIEW_ANY) !== 0;
    }

    /** @return bool */
    function following_submission(PaperInfo $prow) {
        $fl = ($prow->is_new() ? self::WATCH_PAPER_REGISTER_ALL : 0)
            | ($prow->timeSubmitted > 0 ? self::WATCH_PAPER_NEWSUBMIT_ALL : 0);
        return $this->allow_admin($prow)
            && ($this->defaultWatch & $fl) !== 0;
    }

    /** @return bool */
    function following_late_withdrawal(PaperInfo $prow) {
        return $this->allow_admin($prow)
            && ($this->defaultWatch & self::WATCH_LATE_WITHDRAWAL_ALL) !== 0;
    }

    /** @return bool */
    function following_final_update(PaperInfo $prow) {
        return $this->allow_admin($prow)
            && ($this->defaultWatch & self::WATCH_FINAL_UPDATE_ALL) !== 0;
    }


    // profile check

    /** @return bool */
    static function profilecheck_name(Contact $user) {
        return $user->firstName !== "" || $user->lastName !== "";
    }

    /** @return bool */
    static function profilecheck_affiliation(Contact $user) {
        return $user->affiliation !== "";
    }

    /** @return bool */
    static function profilecheck_pc(Contact $user) {
        return $user->has_review()
            || ($user->collaborators()
                && (!$user->conf->has_topics()
                    || $user->conf->opt("allowNoTopicInterests")
                    || $user->topic_interest_map()));
    }


    // deadlines

    /** @param array<string,mixed> $base
     * @param ?PaperInfo $prow
     * @return object */
    function status_json($base = [], $prow = null) {
        // Return cleaned deadline-relevant settings that this user can see.
        $dl = (object) $base;
        $dl->now = Conf::$unow;
        $dl->email = $this->email ? : null;
        if (($disabled = $this->is_disabled())) {
            $dl->disabled = true;
        }
        if ($this->privChair) {
            $dl->is_admin = true;
        } else if ($this->is_track_manager()) {
            $dl->is_track_admin = true;
        }
        if ($this->is_author()) {
            $dl->is_author = true;
        }
        $dl->sub = (object) [];
        $graces = [];

        // submissions
        // XXX submission rounds
        $sr = $prow ? $prow->submission_round() : $this->conf->unnamed_submission_round();
        $dl->sub->open = $sr->open > 0 && $sr->open <= Conf::$now;
        if ($sr->submit > 0) {
            $dl->sub->sub = $sr->submit;
        }
        $sub_graces = [];
        if ($sr->register > 0
            && ($sr->submit <= 0 || $sr->register < $sr->submit)) {
            $dl->sub->reg = $sr->register;
            $sub_graces[] = "reg";
        }
        if ($sr->open > 0
            && $sr->open <= Conf::$now
            && $sr->grace > 0) {
            $sub_graces[] = "sub";
            array_push($graces, $dl->sub, $sr->grace, $sub_graces);
        }

        $sb = $this->conf->submission_blindness();
        if ($sb === Conf::BLIND_ALWAYS) {
            $dl->sub->blind = true;
        } else if ($sb === Conf::BLIND_OPTIONAL) {
            $dl->sub->blind = "optional";
        } else if ($sb === Conf::BLIND_UNTILREVIEW) {
            $dl->sub->blind = "until-review";
        }

        // responses
        $dlresps = [];
        foreach ($this->reportable_response_rounds(true) as $rrd) {
            $dlresp = (object) ["open" => $rrd->open, "done" => $rrd->done];
            $dlresps[$rrd->name] = $dlresp;
            if ($rrd->grace) {
                array_push($graces, $dlresp, $rrd->grace, ["done"]);
            }
        }
        if (!empty($dlresps)) {
            $dl->resps = $dlresps;
        }

        // final copy deadlines
        if ($sr->final_open > 0
            && !$disabled) {
            $dl->final = (object) ["open" => true];
            if (($t = $sr->final_deadline_for_display())) {
                if ($t < Conf::$now && $sr->final_done > $t) {
                    // soft deadline passed; report the hard deadline
                    $t = $sr->final_done;
                }
                $dl->final->done = $t;
                if ($t === $sr->final_done) {
                    $dl->final->ishard = true;
                }
            }
            if ($sr->final_grace > 0) {
                array_push($graces, $dl->final, $sr->final_grace, ["done"]);
            }
        }

        // reviewer deadlines
        $rev_open = $this->conf->time_review_open();
        if ($disabled) {
            // do not show reviewer deadlines
        } else if ($this->is_reviewer() && $rev_open) {
            $dl->rev = (object) ["open" => true];
        } else if ($this->privChair) {
            $dl->rev = (object) [];
        }
        if (isset($dl->rev)) {
            $dl->revs = [];
            $rtype = $this->isPC ? REVIEW_PC : REVIEW_EXTERNAL;
            foreach ($this->reportable_review_rounds() as $i => $round_name) {
                $s = $this->conf->review_deadline($i, $rtype, false);
                $h = $this->conf->review_deadline($i, $rtype, true);
                $dl->revs[$round_name] = $dlround = (object) [];
                if ($rev_open) {
                    $dlround->open = true;
                }
                if ($h && ($h < Conf::$now || $s < Conf::$now)) {
                    $dlround->done = $h;
                    $dlround->ishard = true;
                } else if ($s) {
                    $dlround->done = $s;
                }
            }
            // blindness
            $rb = $this->conf->review_blindness();
            if ($rb === Conf::BLIND_OPTIONAL) {
                $dl->rev->blind = "optional";
            } else if ($rb !== Conf::BLIND_NEVER) {
                $dl->rev->blind = true;
            }
            if ($this->conf->time_some_author_view_review()) {
                $dl->rev->some_author_can_view = true;
            }
        }

        // grace periods: give a minute's notice of an impending grace
        // period
        for ($i = 0; $i !== count($graces); $i += 3) {
            $dlx = $graces[$i];
            foreach ($graces[$i + 2] as $k) {
                if (($dlx->$k ?? 0) > 0
                    && $dlx->$k - 30 < Conf::$now
                    && $dlx->$k + $graces[$i + 1] >= Conf::$now) {
                    $kgrace = "{$k}_ingrace";
                    $dlx->$kgrace = true;
                }
            }
        }

        // add meeting tracker
        if (($this->isPC || $this->tracker_kiosk_state > 0)
            && !$disabled
            && $this->can_view_tracker()) {
            MeetingTracker::my_deadlines($dl, $this);
        }

        // permissions
        if ($prow && !$disabled) {
            $dl->perm = [];
            if (($perm = $this->paper_permission_json($prow))) {
                $dl->perm[$prow->paperId] = $perm;
            }
        }

        return $dl;
    }

    /** @return ?object */
    private function paper_permission_json(PaperInfo $prow) {
        if (!$this->can_view_paper($prow)) {
            return null;
        }
        $perm = (object) [];
        $rights = $this->rights($prow);
        if ($rights->allow_admin()) {
            $perm->allow_administer = true;
        }
        if (($admin = $rights->is_admin())) {
            $perm->can_administer = true;
        }
        if ($rights->is_author()) {
            $perm->is_author = true;
        }
        if ($rights->act_author_view()) {
            $perm->act_author_view = true;
        }
        if ($this->can_edit_some_review($prow)) {
            $perm->can_review = true;
        }
        if (($caddf = $this->new_comment_topics($prow, $rights)) !== 0) {
            if (($caddf & CommentInfo::CT_SUBMIT) !== 0) {
                $perm->can_comment = true;
            } else {
                $perm->can_comment = "override";
            }
            if (($caddf & CommentInfo::CT_TOPIC_PAPER) !== 0) {
                $perm->comment_topics[] = "paper";
            }
            if (($caddf & CommentInfo::CT_TOPIC_REVIEW) !== 0) {
                $perm->comment_topics[] = "rev";
            }
            if (($caddf & CommentInfo::CT_TOPIC_DECISION) !== 0) {
                $perm->comment_topics[] = "dec";
            }
        }
        foreach ($this->reportable_response_rounds(false) as $rrd) {
            $crow = CommentInfo::make_response_template($rrd, $prow);
            $v = $this->can_edit_response($prow, $crow);
            if ($v && $admin && !$prow->author_user()->can_edit_response($prow, $crow)) {
                $v = "override";
            }
            if ($v) {
                $perm->can_respond = true;
                $perm->response_rounds[$rrd->name] = $v;
            }
        }
        if ((($caddf & CommentInfo::CT_TOPIC_REVIEW) !== 0
             || $this->can_view_review($prow, null))
            && $prow->can_author_view_submitted_review()) {
            $perm->some_author_can_view_review = true;
        }
        if ((($caddf & CommentInfo::CT_TOPIC_DECISION) !== 0
             || $this->can_view_decision($prow))
            && $prow->can_author_view_decision()) {
            $perm->some_author_can_view_decision = true;
        }
        if ($this->isPC
            && !$this->conf->time_some_external_reviewer_view_comment()) {
            $perm->some_external_reviewer_can_view_comment = false;
        }
        if ($this->_review_tokens) {
            $tokens = [];
            foreach ($prow->all_reviews() as $rrow) {
                if ($rrow->reviewToken !== 0
                    && in_array($rrow->reviewToken, $this->_review_tokens, true))
                    $tokens[$rrow->reviewToken] = true;
            }
            if (!empty($tokens)) {
                $perm->review_tokens = array_map("encode_token", array_keys($tokens));
            }
        }
        return $perm;
    }

    /** @param bool $relevant
     * @return list<ResponseRound> */
    function reportable_response_rounds($relevant) {
        if (($this->conf->setting("resp_active") ?? 0) <= 0
            || (!$this->isPC && !$this->is_author())
            || $this->is_disabled()) {
            return [];
        }
        if ($relevant) {
            return $this->relevant_response_rounds();
        }
        return $this->conf->response_round_list();
    }

    /** @return array<int,string> */
    function reportable_review_rounds() {
        if (!$this->conf->time_review_open()
            || !$this->is_reviewer()
            || $this->is_disabled()) {
            return [];
        }
        return $this->conf->defined_rounds();
    }

    /** @return bool */
    function has_reportable_deadline() {
        foreach ($this->relevant_submission_rounds() as $sr) {
            if ($sr->register > 0 || $sr->submit > 0)
                return true;
        }
        return !empty($this->reportable_response_rounds(true))
            || !empty($this->reportable_review_rounds());
    }


    // papers

    /** @param array{paperId?:list<int>|PaperIDSet} $options
     * @return PaperInfoSet|Iterable<PaperInfo> */
    function paper_set($options) {
        return $this->conf->paper_set($options, $this);
    }

    /** @param int $pid
     * @return ?PaperInfo */
    function paper_by_id($pid, $options = []) {
        return $this->conf->paper_by_id($pid, $this, $options);
    }

    /** @param int $pid
     * @return PaperInfo */
    function checked_paper_by_id($pid, $options = []) {
        return $this->conf->checked_paper_by_id($pid, $this, $options);
    }


    /** @param int $pid
     * @param Contact $reviewer
     * @param int $type
     * @return ReviewInfo */
    function assign_review_prop($pid, $reviewer, $type, $extra = []) {
        assert($reviewer->contactId > 0);
        $result = $this->conf->qe("select * from PaperReview where paperId=? and contactId=?", $pid, $reviewer->contactId);
        $rrow = ReviewInfo::fetch($result, null, $this->conf)
            ?? ReviewInfo::make_db_default($this->conf);
        Dbl::free($result);
        $oldtype = $rrow->reviewType;
        $oldrflags = $rrow->rflags;
        $type = max((int) $type, 0);
        assert($type >= 0 && $oldtype >= 0);
        $round = $extra["round_number"] ?? null;

        // can't delete a review that's in progress
        if ($type === 0
            && $oldtype > 0
            && $rrow->reviewStatus >= ReviewInfo::RS_DRAFTED) {
            $type = $oldtype >= REVIEW_SECONDARY ? REVIEW_PC : $oldtype;
        }

        // PC members always get PC reviews
        if ($type === REVIEW_EXTERNAL
            && ($reviewer->roles & Contact::ROLE_ANYPC) !== 0) {
            $type = REVIEW_PC;
        }

        // new external reviews are redirected to the primary
        if ($type === REVIEW_EXTERNAL
            && $oldtype === 0
            && $reviewer->primaryContactId > 0) {
            return $this->assign_review_prop($pid, $this->conf->user_by_id($reviewer->primaryContactId), $type, $extra);
        }

        // update rflags
        $rflags = ($oldrflags & ~ReviewInfo::RFM_TYPES) | ($type ? (1 << $type) : 0);
        if ($type !== 0) {
            if (($extra["ghost"] ?? false)
                && ($rflags & ReviewInfo::RFM_NONEMPTY) === 0) {
                $rflags &= ~ReviewInfo::RF_LIVE;
            } else {
                $rflags |= ReviewInfo::RF_LIVE;
            }
            if ($type > REVIEW_PC) {
                $rflags &= ~ReviewInfo::RF_SELF_ASSIGNED;
            } else if ($oldtype === 0
                       && ($extra["selfassign"] ?? false)) {
                $rflags |= ReviewInfo::RF_SELF_ASSIGNED;
            }
            if ($oldtype === 0 && $this->conf->is_review_blind(null)) {
                $rflags |= ReviewInfo::RF_BLIND;
            }
        }

        // return if unchanged
        if ($rflags === $oldrflags
            && ($type === 0 || $round === null || $round === $rrow->reviewRound)) {
            return $rrow;
        }

        // delete review uses separate path
        if ($type === 0) {
            $rrow->set_reviewer($reviewer);
            $rrow->set_prop("reviewType", 0);
            $rrow->set_prop("rflags", $rflags);
            return $rrow;
        }

        // create or modify review
        if ($oldtype === 0) {
            $round = $round ?? $this->conf->assignment_round($type === REVIEW_EXTERNAL);
            assert($round !== null); // `null` should not happen
            $rrow->set_prop("paperId", $pid);
            $rrow->set_prop("contactId", $reviewer->contactId);
            $rrow->set_prop("reviewType", $type);
            $rrow->set_prop("rflags", $rflags);
            $rrow->set_prop("reviewNeedsSubmit", 1);
            if ($extra["mark_notify"] ?? null) {
                $rrow->set_prop("timeRequestNotified", Conf::$now);
            }
            if ($extra["token"] ?? null) {
                $rrow->set_prop("reviewToken", $this->conf->id_randomizer()->reserve(DatabaseIDRandomizer::REVIEWTOKEN));
            }
        } else {
            $rrow->set_prop("reviewType", $type);
            $rrow->set_prop("rflags", ($oldrflags & ~ReviewInfo::RFM_ASSIGN) | $rflags);
            if ($type !== REVIEW_SECONDARY
                && $oldtype === REVIEW_SECONDARY) {
                $rrow->set_prop("reviewNeedsSubmit", $rrow->reviewStatus < ReviewInfo::RS_APPROVED ? 1 : 0);
            }
        }
        $rrow->set_prop("reviewBlind", ($rrow->rflags & ReviewInfo::RF_BLIND) !== 0 ? 1 : 0);
        if ($round !== null) {
            $rrow->set_prop("reviewRound", $round);
        }
        if ($oldtype === 0
            || (($oldtype === REVIEW_EXTERNAL || $oldtype === REVIEW_PC)
                && $type > REVIEW_PC)) {
            // a new review, or promotion of an external/optional-PC review into
            // a chair-managed assignment, belongs to the acting administrator;
            // this prevents a stale requester from retaining rights over it
            $rrow->set_prop("timeRequested", Conf::$now);
            $new_requester_cid = $this->contactId;
            if (($new_requester = $extra["requester_contact"] ?? null)) {
                $new_requester_cid = $new_requester->contactId;
            }
            $rrow->set_prop("requestedBy", $new_requester_cid);
        }
        $rrow->set_reviewer($reviewer);
        return $rrow;
    }

    /** @param int $pid
     * @param Contact $reviewer
     * @param int $type
     * @return int|false */
    function assign_review($pid, $reviewer, $type, $extra = []) {
        for ($n = 0; $n !== 3; ++$n) {
            $rrow = $this->assign_review_prop($pid, $reviewer, $type, $extra);
            $sp = $rrow->save_prop(null, ReviewInfo::SAVEF_CHECK_RFLAGS);
            if ($sp >= 0) {
                $rrow->commit_prop_assignment($this, $extra);
                return $rrow->reviewId;
            } else if ($sp !== ReviewInfo::SAVERET_CONFLICT) {
                break;
            }
        }
        return false;
    }

    /** @return array */
    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        $a = ["email" => $this->email];
        if ($this->cdb_confid !== 0) {
            $a["contactDbId"] = $this->contactDbId;
            $a["cdb_confid"] = $this->cdb_confid;
        } else {
            $a["contactId"] = $this->contactId;
        }
        $a["roles"] = $this->roles;
        return $a;
    }
}
