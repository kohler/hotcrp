<?php
// api_requestreview.php -- HotCRP review-request API calls
// Copyright (c) 2008-2026 Eddie Kohler; see LICENSE.

class RequestReview_API {
    /** Parse a review round given by name or by number.
     * @param string $s
     * @return ?int */
    static private function parse_round(Conf $conf, $s) {
        if (ctype_digit($s)
            && ($n = stoi($s)) !== null
            && ($n === 0 || $conf->round_suffix($n) !== "")) {
            return $n;
        }
        $rname = $conf->sanitize_round_name($s);
        return $rname === false ? null : $conf->round_number($rname);
    }

    /** Parse the `reason` parameter, truncating it to fit the database.
     * @return string */
    static private function parse_reason(Qrequest $qreq) {
        $reason = trim(convert_to_utf8($qreq->reason ?? ""));
        if (strlen($reason) > 32767) {
            $reason = UnicodeHelper::utf8_truncate_invalid(substr($reason, 0, 32767));
        }
        return $reason;
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function requestreview($user, $qreq, $prow) {
        $conf = $user->conf;
        $round = null;
        if ((string) $qreq->round !== ""
            && ($round = self::parse_round($conf, (string) $qreq->round)) === null) {
            return JsonResult::make_parameter_error("round", "<0>Review round not found");
        }

        if (($whyNot = $user->perm_request_review($prow, $round, true))) {
            return JsonResult::make_message_list(403, $whyNot->message_list());
        }

        // check proposal:
        // - check reviewer email validity
        if (!isset($qreq->email)) {
            return JsonResult::make_missing_error("email");
        }
        $email = $qreq->email = trim($qreq->email);
        if ($email === "" || $email === "newanonymous") {
            return self::requestreview_anonymous($user, $qreq, $prow);
        }
        $reviewer = $conf->user_by_email($email);
        if (!$reviewer && !validate_email($email)) {
            return JsonResult::make_parameter_error("email", "<0>Invalid email address");
        }

        // - redirect to primary
        $pemail = $email;
        $cdb_reviewer = null;
        if ($reviewer && $reviewer->should_use_primary("extrev")) {
            $reviewer = $conf->user_by_id($reviewer->primaryContactId);
            $pemail = $reviewer->email;
        } else if (!$reviewer) {
            $cdb_reviewer = $conf->cdb_user_by_email($email);
            if ($cdb_reviewer && $cdb_reviewer->should_use_primary("extrev")) {
                $cdb_reviewer = $conf->cdb_user_by_id($cdb_reviewer->primaryContactId);
                $pemail = $cdb_reviewer->email;
                $reviewer = $conf->user_by_email($pemail);
            }
        }

        $ml = $mlx = [];
        $msgemail = $email;
        $can_manage = $user->can_manage_reviews($prow);
        $msgadmin = $user->allow_manage_reviews($prow) || $user->privChair;
        if ($msgadmin && strcasecmp($msgemail, $pemail) !== 0) {
            $msgemail = $pemail;
            $mlx[] = MessageItem::inform_at("email", $conf->_("<0>{} is {}’s primary account", $pemail, $email));
        }

        // - check for existing review
        if ($reviewer && ($rrows = $prow->reviews_by_user($reviewer))) {
            $visible = false;
            foreach ($rrows as $rrow) {
                if ($user->can_view_review_identity($prow, $rrow)) {
                    $visible = true;
                    break;
                }
            }
            if ($msgadmin || $visible) {
                $ml[] = MessageItem::error_at("email", $conf->_("<0>{} is already reviewing this {submission}", $msgemail));
            } else {
                self::request_generic_error($ml, $conf, $msgemail);
            }
            return self::request_finish_deny($user, $prow, $msgemail, $ml, $mlx);
        }

        // - check for existing request
        $request = self::request_by_paper_email($prow, $pemail);
        if ($request && !$user->allow_manage_reviews($prow)) {
            if ($msgadmin || $user->can_view_review_identity($prow, null)) {
                $ml[] = MessageItem::error_at("email", $conf->_("<0>{} is already a requested reviewer", $msgemail));
            } else {
                self::request_generic_error($ml, $conf, $msgemail);
            }
            return self::request_finish_deny($user, $prow, $msgemail, $ml, $mlx);
        } else if ($request) {
            self::update_qreq_from_request($qreq, $request);
        }

        // - check for existing refusal
        if ($reviewer) {
            $refusal = ($prow->review_refusals_by_user($reviewer))[0] ?? null;
        } else {
            $refusal = ($prow->review_refusals_by_email($pemail))[0] ?? null;
        }
        if ($refusal
            && (!$can_manage || !friendly_boolean($qreq->override))) {
            if ($msgadmin || $user->can_view_review_identity($prow, null)) {
                if ($reviewer
                    && ($refusal->refusedBy == $reviewer->contactId
                        || ($refusal->refusedBy === null
                            && $refusal->reason !== "request denied by chair"))) {
                    $ml[] = MessageItem::error_at("email", $conf->_("<0>{} has declined to review this {submission}", $msgemail));
                } else {
                    $ml[] = MessageItem::error_at("email", $conf->_("<0>An administrator denied a previous request for {} to review this {submission}", $msgemail));
                }
                if (($r = $refusal->viewable_reason($user, $prow, true)) !== null) {
                    $ml[] = MessageItem::inform_at("email", "<0>They offered this reason: “{$r}”");
                }
            } else {
                self::request_generic_error($ml, $conf, $msgemail);
            }
            if ($user->allow_manage_reviews($prow)) {
                $ml[] = MessageItem::error_at("override", "");
            }
            return self::request_finish_deny($user, $prow, $msgemail, $ml, $mlx);
        }

        // - check for conflict
        if ($reviewer && $prow->has_conflict($reviewer)) {
            if ($msgadmin || $user->can_view_conflicts($prow)) {
                $ml[] = MessageItem::error_at("email", $conf->_("<0>{} has a conflict with this {submission}", $msgemail));
            } else {
                self::request_generic_error($ml, $conf, $msgemail);
            }
            return self::request_finish_deny($user, $prow, $msgemail, $ml, $mlx);
        }

        // If we get to this point, the request will be attempted, so the
        // requester may learn about primary email differences.
        if (empty($mlx) && strcasecmp($email, $pemail) !== 0) {
            $mlx[] = MessageItem::inform_at("email", $conf->_("<0>{} is {}’s primary account", $pemail, $email));
        }

        // construct reviewer contact (maybe not saved)
        $xreviewer = $reviewer ?? $conf->cdb_user_by_email($pemail);
        if (!$xreviewer) {
            $name_args = Author::make_keyed([
                "firstName" => $qreq->given_name ?? $qreq->firstName,
                "lastName" => $qreq->family_name ?? $qreq->lastName,
                "name" => $qreq->name,
                "affiliation" => $qreq->affiliation,
                "email" => $pemail
            ]);
            $xreviewer = Contact::make_keyed($conf, $name_args->unparse_nea_json());
        }

        // load requester, reason
        if ($request && $can_manage) {
            $requester = $conf->user_by_id($request->requestedBy, USER_SLICE) ?? $user;
        } else {
            $requester = $user;
        }
        $reason = self::parse_reason($qreq);

        // load potential conflict
        $potconflist = $prow->potential_conflict_list($xreviewer);
        $notrack = $reviewer
            && $reviewer->is_pc_member()
            && !$reviewer->pc_track_assignable($prow);

        // check whether to make a proposal
        $extrev_chairreq = $conf->setting("extrev_chairreq");
        if ($can_manage
            ? ($potconflist || $notrack) && !friendly_boolean($qreq->override)
            : $extrev_chairreq === 1
              || ($extrev_chairreq === 2 && ($potconflist || $notrack))) {
            $conf->qe("insert into ReviewRequest set paperId=?, email=?, firstName=?, lastName=?, affiliation=?, requestedBy=?, timeRequested=?, reason=?, reviewRound=? on duplicate key update paperId=paperId",
                $prow->paperId, $pemail, $xreviewer->firstName, $xreviewer->lastName,
                $xreviewer->affiliation, $user->contactId, Conf::$now, $reason, $round);
            if ($can_manage) {
                if ($potconflist) {
                    $ml[] = MessageItem::warning_note_at("email", $conf->_("<0>{} has a potential conflict with this {submission}, so you must approve this request for it to take effect", $xreviewer->name(NAME_E)));
                    $ml[] = MessageItem::inform_at("email", "<5>" . $potconflist->tooltip_html($prow));
                } else {
                    $ml[] = MessageItem::warning_note_at("email", $conf->_("<0>{} could not normally be assigned to review this {submission}, so you must approve this request for it to take effect", $xreviewer->name(NAME_E)));
                }
            } else if ($extrev_chairreq === 2) {
                if ($potconflist || !$user->can_view_pc()) {
                    $ml[] = MessageItem::warning_note_at("email", $conf->_("<0>{} has a potential conflict with this {submission}, so an administrator must approve your review request for it to take effect", $xreviewer->name(NAME_E)));
                    if ($potconflist && $user->can_view_authors($prow)) {
                        $ml[] = MessageItem::inform_at("email", "<5>" . $potconflist->tooltip_html($prow));
                    }
                } else {
                    $ml[] = MessageItem::warning_note_at("email", $conf->_("<0>{} could not normally be assigned to review this {submission}, so an administrator must approve your review request for it to take effect", $xreviewer->name(NAME_E)));
                }
            } else {
                $ml[] = MessageItem::warning_note_at("email", "<5>Proposed an external review from " . $xreviewer->name_h(NAME_E));
                $ml[] = MessageItem::inform_at("email", "<0>An administrator must approve this proposal for it to take effect.");
            }
            $user->log_activity("Review proposal added for {$pemail}", $prow);
            $conf->update_automatic_tags($prow, SearchTerm::ABOUT_REVIEWS);
            HotCRPMailer::send_administrators("@proposereview", $prow,
                                              ["requester_contact" => $requester,
                                               "reviewer_contact" => $xreviewer,
                                               "reason" => $reason]);
            array_push($ml, ...$mlx);
            return new JsonResult(["ok" => true, "action" => "propose", "message_list" => $ml]);
        }

        // if we get here, we will (try to) assign a review

        // create account
        $reviewer = $reviewer ?? $xreviewer->store(0, $user);
        if (!$reviewer) {
            $ml[] = MessageItem::error("<0>Review assignment error: Could not create account");
            return JsonResult::make_message_list(400, $ml);
        } else if ($reviewer->is_disabled()) {
            $ml[] = MessageItem::error_at("email", "<0>Review assignment error: The account for " . $reviewer->name(NAME_E) . " is disabled");
            array_push($ml, ...$mlx);
            return JsonResult::make_message_list(403, $ml);
        }

        // assign review
        $user->assign_review($prow->paperId, $reviewer, REVIEW_EXTERNAL,
                             ["mark_notify" => true,
                              "requester_contact" => $requester,
                              "requested_email" => $reviewer->email,
                              "round_number" => $round]);

        // send confirmation mail
        HotCRPMailer::send_to($reviewer, "@requestreview", [
            "prow" => $prow, "rrow" => $prow->fresh_review_by_user($reviewer),
            "requester_contact" => $requester, "reason" => $reason
        ]);

        $ml[] = MessageItem::success_at("email", "<0>Requested a review from " . $reviewer->name(NAME_E));
        if ($reviewer->is_bot()) {
            // the assignment happened; the mail did not, and saying so here is
            // cheaper than a chair wondering why nothing arrived
            $ml[] = MessageItem::inform_at("email", "<0>Bot accounts are not notified by mail.");
        }
        array_push($ml, ...$mlx);
        return new JsonResult(["ok" => true, "action" => "request", "message_list" => $ml]);
    }

    static private function request_generic_error(&$ml, Conf $conf, $email) {
        $ml[] = MessageItem::error_at("email", $conf->_("<0>{} cannot be asked to review this {submission}", $email));
        $ml[] = MessageItem::inform_at("email", $conf->_("<0>They may be conflicted, they may have been asked already, or an administrator may have denied the request."));
    }

    /** @return JsonResult */
    static private function request_finish_deny(Contact $user, PaperInfo $prow, $msgemail, $ml, $mlx) {
        $user->log_activity("Review proposal denied for {$msgemail}", $prow);
        array_push($ml, ...$mlx);
        return JsonResult::make_message_list($ml);
    }

    /** @return ReviewRequestInfo */
    static private function request_by_paper_email(PaperInfo $prow, $email) {
        $result = $prow->conf->qe("select * from ReviewRequest where paperId=? and email=?", $prow->paperId, $email);
        $request = ReviewRequestInfo::fetch($result, $prow->conf);
        $result->close();
        return $request;
    }

    static private function update_qreq_from_request(Qrequest $qreq, ReviewRequestInfo $request) {
        if (!isset($qreq->given_name) && !isset($qreq->firstName) && !isset($qreq->name)) {
            $qreq->given_name = $request->firstName;
        }
        if (!isset($qreq->family_name) && !isset($qreq->lastName) && !isset($qreq->name)) {
            $qreq->family_name = $request->lastName;
        }
        if (!isset($qreq->affiliation)) {
            $qreq->affiliation = $request->affiliation;
        }
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function requestreview_anonymous($user, $qreq, $prow) {
        if (trim((string) $qreq->firstName) !== ""
            || trim((string) $qreq->lastName) !== "") {
            return JsonResult::make_error(400, "<0>An email address is required to request a review");
        }
        if (!$user->allow_manage_reviews($prow)) {
            return JsonResult::make_error(403, "<0>Only administrators can request anonymous reviews");
        }
        $aset = (new AssignmentSet($user))->set_override_conflicts(true);
        $aset->enable_papers($prow);
        $aset->parse("paper,action,user\n{$prow->paperId},review,newanonymous\n");
        if (!$aset->execute()) {
            return new JsonResult(["ok" => false, "message_list" => $aset->message_list()]);
        }
        $aset_csv = $aset->make_acsv();
        assert($aset_csv->count() === 1);
        $row = $aset_csv->row(0);
        assert(isset($row["review_token"]));
        $token = $row["review_token"];
        $mi = MessageItem::success("<0>Created anonymous review with review token ‘{$token}’");
        return new JsonResult(["ok" => true, "action" => "token", "review_token" => $token, "message_list" => [$mi]]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function denyreview($user, $qreq, $prow) {
        if (!$user->allow_manage_reviews($prow)) {
            return JsonResult::make_permission_error();
        }
        $email = trim((string) $qreq->email);
        if ($email === "") {
            return JsonResult::make_parameter_error("email", "<0>Invalid email address");
        }
        $user->conf->qe("lock tables ReviewRequest write, PaperReviewRefused write, ContactInfo read");
        $request = $user->conf->fetch_first_object("select * from ReviewRequest where paperId=? and email=?", $prow->paperId, trim($qreq->email));
        if (!$request) {
            $user->conf->qe("unlock tables");
            return JsonResult::make_not_found_error("email", "<0>Request not found");
        }
        // Need to be careful and not expose inappropriate information:
        // this email comes from the chair, who can see all, but goes to a PC
        // member, who can see less.
        $requester = $user->conf->user_by_id($request->requestedBy);
        $reviewer = $user->conf->user_by_email($email);
        $reason = self::parse_reason($qreq);

        $user->conf->qe("delete from ReviewRequest where paperId=? and email=?",
            $prow->paperId, $email);
        $user->conf->qe("insert into PaperReviewRefused set paperId=?, email=?, contactId=?, firstName=?, lastName=?, affiliation=?, requestedBy=?, timeRequested=?, refusedBy=?, timeRefused=?, reason=?, refusedReviewType=?, reviewRound=?",
            $prow->paperId, $email, $reviewer ? $reviewer->contactId : 0,
            $request->firstName, $request->lastName, $request->affiliation,
            $request->requestedBy, $request->timeRequested,
            $user->contactId, Conf::$now, $reason, REVIEW_EXTERNAL,
            $request->reviewRound);
        $user->conf->qe("unlock tables");

        $reviewer_contact = Author::make_keyed([
            "firstName" => $reviewer ? $reviewer->firstName : $request->firstName,
            "lastName" => $reviewer ? $reviewer->lastName : $request->lastName,
            "affiliation" => $reviewer ? $reviewer->affiliation : $request->affiliation,
            "email" => $email
        ]);
        HotCRPMailer::send_to($requester, "@denyreviewrequest", [
            "prow" => $prow,
            "reviewer_contact" => $reviewer_contact,
            "reason" => $reason
        ]);

        $user->log_activity_for($requester, "Review proposal denied for {$email}", $prow);
        $prow->conf->update_automatic_tags($prow, SearchTerm::ABOUT_REVIEWS);
        return new JsonResult(["ok" => true, "action" => "deny"]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @param ?ReviewInfo $rrow
     * @param ?ReviewRefusalInfo $refrow
     * @return ?JsonResult */
    static function allow_accept_decline($user, $qreq, $prow, $rrow, $refrow) {
        if (!$user->scope_allows(TokenScope::S_REV_WRITE, $prow)) {
            return JsonResult::make_scope_error($qreq, TokenScope::S_REV_WRITE);
        }
        if ($user->can_manage_reviews($prow)) {
            if (!$rrow && !$refrow) {
                return JsonResult::make_not_found_error("r", "<0>Review does not exist");
            }
            return null;
        }
        if ($rrow) {
            $viewable = $user->can_view_review_assignment($prow, $rrow);
            if ($viewable && $user->is_my_review($rrow)) {
                return null;
            }
        } else if ($refrow) {
            if ($user->contactXid === $refrow->contactId
                || ($refrow->email && strcasecmp($user->email, $refrow->email) === 0)
                || $user->reviewer_capability($prow) === $refrow->contactId) {
                return null;
            }
            $viewable = $user->can_view_review_meta($prow, $refrow);
        } else {
            $viewable = false;
        }
        if (!$viewable) {
            return JsonResult::make_not_found_error("r", "<0>Review does not exist, or you’re not allowed to view it");
        }
        return JsonResult::make_permission_error("r");
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @return ?PaperInfo */
    static private function review_refusal_paper($user, $qreq) {
        $pid = stoi($qreq->p);
        if ($pid === null) {
            return null;
        }
        $prow = $user->conf->paper_by_id($pid, $user);
        if ($prow && $prow->review_refusals_by_user($user)) {
            return $prow;
        }
        return null;
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function acceptreview($user, $qreq, $prow) {
        // check `p` parameter
        // maybe user can view paper because of a declined review
        $prow = $prow ?? self::review_refusal_paper($user, $qreq);
        if (!$prow) {
            return $user->conf->paper_error_json_result($qreq->annex("paper_whynot"));
        }

        // check `r` parameter, set redirect
        $r = stoi($qreq->r);
        if ($r === null) {
            return JsonResult::make_parameter_error("r");
        }
        $review_site_relative = $prow->conf->hoturl("review", ["p" => $prow->paperId, "r" => $r], Conf::HOTURL_SITEREL);

        $rrow = $prow->review_by_id($r);
        $refrow = $prow->review_refusal_by_id($r);
        if (($jr = self::allow_accept_decline($user, $qreq, $prow, $rrow, $refrow))) {
            return $jr;
        }
        $rrow_cid = $rrow ? $rrow->contactId : ($refrow ? $refrow->contactId : 0);
        if (!$user->can_manage_reviews($prow)
            && $prow->has_conflict($rrow_cid)) {
            return JsonResult::make_permission_error("r", $prow->conf->_("<0>You have a conflict with {submission} #{$prow->paperId}"));
        }

        if (!$rrow) {
            $rrow = ReviewInfo::reconstruct_refusal($user, $refrow);
            $prow->conf->qe("delete from PaperReviewRefused where refusedReviewId=?",
                $refrow->refusedReviewId);
        }

        if ($rrow->reviewStatus < ReviewInfo::RS_ACKNOWLEDGED) {
            $rv = (new ReviewValues($user))->set_req_ready(false);
            $rv->check_and_save($prow, $rrow);
        }

        return new JsonResult([
            "ok" => true,
            "action" => "accept",
            "review_site_relative" => $review_site_relative
        ]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function declinereview($user, $qreq, $prow) {
        // check `p` parameter
        // maybe user can view paper because of a declined review
        $prow = $prow ?? self::review_refusal_paper($user, $qreq);
        if (!$prow) {
            return $user->conf->paper_error_json_result($qreq->annex("paper_whynot"));
        }
        $prow->ensure_full_reviews();
        $prow->ensure_reviewer_names();

        // check `r` parameter, set redirect
        $r = stoi($qreq->r);
        if ($r === null) {
            return JsonResult::make_parameter_error("r");
        }
        $review_site_relative = $prow->conf->hoturl("review", ["p" => $prow->paperId, "r" => $r], Conf::HOTURL_SITEREL);

        $reason = self::parse_reason($qreq);
        if ($reason === "" || $reason === "Optional explanation") {
            $reason = null;
        }

        $rrow = $prow->review_by_id($r);
        $refrow = $prow->review_refusal_by_id($r);
        if (($jr = self::allow_accept_decline($user, $qreq, $prow, $rrow, $refrow))) {
            return $jr;
        } else if ($rrow && $rrow->reviewStatus >= ReviewInfo::RS_DELIVERED) {
            return JsonResult::make_permission_error("r", "<0>Review has already been submitted");
        } else if ($rrow && $rrow->reviewType >= REVIEW_SECONDARY) {
            $jr = JsonResult::make_permission_error("r", "<0>Primary and secondary reviews can’t be declined");
            $jr->content["message_list"][] = MessageItem::inform_at("r", "<0>Contact the PC chairs directly if you really cannot finish this review.");
            return $jr;
        }
        $rrid = $rrow ? $rrow->reviewId : $refrow->refusedReviewId;

        // commit refusal to database
        if ($rrow) {
            // a decline performed through a review token must not record the
            // token holder's identity (like every other token action); attribute
            // it to the anonymous review slot and skip the action log
            $anon = (bool) $user->active_review_token_for($prow, $rrow);
            $refusedBy = $anon ? $rrow->contactId : $user->contactId;
            $prow->conf->qe("insert into PaperReviewRefused
                set paperId=?, email=?, contactId=?,
                    requestedBy=?, timeRequested=?, refusedBy=?,
                    timeRefused=?, reason=?, refusedReviewType=?,
                    refusedReviewId=?, reviewRound=?
                on duplicate key update reason=coalesce(?,reason)",
                $prow->paperId, $rrow->reviewer()->email, $rrow->contactId,
                $rrow->requestedBy, $rrow->timeRequested, $refusedBy,
                Conf::$now, $reason, $rrow->reviewType,
                $rrid, $rrow->reviewRound,
                $reason);

            // maybe add capability to URL; otherwise user will immediately be
            // denied access. (Make it now: deletion clears `reviewId`.)
            $tok = null;
            if ($user->contactXid === $rrow->contactId) {
                $tok = ReviewAccept_Capability::make($rrow, true);
            }

            // record snapshot of review, then delete review
            $rrow->delete($user, ["action" => "declined", "snapshot" => true, "no_log" => $anon]);

            // send mail to requesters
            // XXX delay this mail by a couple minutes
            if ($rrow->requestedBy > 0
                && ($requser = $user->conf->user_by_id($rrow->requestedBy))) {
                HotCRPMailer::send_to($requser, "@declinereviewrequest", [
                    "prow" => $prow,
                    "reviewer_contact" => $rrow->reviewer(),
                    "reason" => $reason
                ]);
            }

            if ($tok) {
                $review_site_relative = $prow->conf->hoturl("review", ["p" => $prow->paperId, "r" => $r, "cap" => $tok->salt], Conf::HOTURL_SITEREL);
            }
        } else if (isset($qreq->reason)) {
            $prow->conf->qe("update PaperReviewRefused set reason=? where paperId=? and refusedReviewId=?", $reason, $prow->paperId, $rrid);
        } else {
            $reason = $refrow->reason;
        }

        return new JsonResult([
            "ok" => true,
            "action" => "decline",
            "reason" => $reason,
            "review_site_relative" => $review_site_relative
        ]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function claimreview($user, $qreq, $prow) {
        $r = stoi($qreq->r);
        if ($r === null) {
            return JsonResult::make_parameter_error("r");
        }
        $review_site_relative = $prow->conf->hoturl("review", ["p" => $prow->paperId, "r" => $r], Conf::HOTURL_SITEREL);

        $rrow = $prow->review_by_id($r);
        if (($jr = self::allow_accept_decline($user, $qreq, $prow, $rrow, null))) {
            return $jr;
        } else if ($rrow->reviewStatus > ReviewInfo::RS_DRAFTED) {
            return JsonResult::make_permission_error("r", "<0>Reviews cannot be reassigned after they are submitted");
        }

        $email = $qreq->email;
        if (!$email
            || ($useridx = Contact::session_index_by_email($qreq, $email)) < 0) {
            return JsonResult::make_permission_error("email", "<0>Reassigning reviews is only possible for accounts to which you are currently signed in");
        }

        $destu = $user->conf->user_by_email($email, USER_SLICE)
            ?? $user->conf->cdb_user_by_email($email);
        if ($destu && !$destu->is_disabled()) {
            $destu->ensure_account_here();
        }
        if (!$destu || $destu->is_disabled() || !$destu->has_account_here()) {
            return JsonResult::make_permission_error("email", "<0>That account is not enabled here");
        } else if ($rrow->is_bot() || $destu->is_bot()) {
            return JsonResult::make_permission_error("email", "<0>Bot reviews cannot be reassigned");
        } else if (!$user->can_manage_reviews($prow)
                   && $prow->has_conflict($destu)) {
            return JsonResult::make_permission_error("email", $prow->conf->_("<0>Account {} has a conflict with {submission} #{}", $email, $prow->paperId));
        }

        $prow->conf->qe("update PaperReview set contactId=? where paperId=? and reviewId=? and contactId=? and reviewSubmitted<=0 and timeApprovalRequested<=0",
            $destu->contactId, $prow->paperId, $rrow->reviewId, $rrow->contactId);
        $oldu = $user->conf->user_by_id($rrow->contactId, USER_SLICE);
        $user->log_activity_for($destu->contactId, "Review {$rrow->reviewId} reassigned from " . ($oldu ? $oldu->email : "<user {$rrow->contactId}>"), $prow);
        $destu->update_cdb_roles();
        if ($oldu) {
            $oldu->update_cdb_roles();
        }

        if ($destu->contactXid !== $user->contactXid) {
            $review_site_relative = "u/{$useridx}/{$review_site_relative}";
        }
        return new JsonResult([
            "ok" => true,
            "action" => "claim",
            "review_site_relative" => $review_site_relative
        ]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param PaperInfo $prow
     * @return JsonResult */
    static function retractreview($user, $qreq, $prow) {
        $xrrows = $xrequests = [];
        $email = trim($qreq->email);
        if ($email === "") {
            return JsonResult::make_missing_error("email");
        }

        if (($u = $user->conf->user_by_email($email, USER_SLICE))) {
            $xrrows = $prow->reviews_by_user($u);
        }
        $result = $user->conf->qe("select * from ReviewRequest where paperId=? and email=?",
            $prow->paperId, $email);
        while (($req = ReviewRequestInfo::fetch($result, $user->conf))) {
            $xrequests[] = $req;
        }
        Dbl::free($result);

        $rrows = array_filter($xrrows, function ($rrow) use ($user, $prow) {
            return $rrow->reviewStatus < ReviewInfo::RS_DRAFTED
                && ($user->can_manage_reviews($prow)
                    || ($user->contactId > 0
                        && $user->contactId == $rrow->requestedBy
                        && $rrow->reviewType < REVIEW_SECONDARY));
        });
        $requests = array_filter($xrequests, function ($req) use ($user, $prow) {
            return $user->can_manage_reviews($prow)
                || ($user->contactId && $user->contactId == $req->requestedBy);
        });

        if (empty($rrows) && empty($requests)) {
            if (!empty($xrrows)
                && ($user->can_manage_reviews($prow)
                    || ($user->contactId && $user->contactId == $xrrows[0]->requestedBy))) {
                return JsonResult::make_permission_error("r", "<0>This review can’t be retracted because the reviewer has already begun their work");
            } else {
                return JsonResult::make_not_found_error(null, "<0>No reviews to retract");
            }
        }

        // commit retraction to database
        foreach ($rrows as $rrow) {
            $rrow->delete($user, ["action" => "retracted", "no_autosearch" => true]);
        }
        foreach ($requests as $req) {
            $user->conf->qe("delete from ReviewRequest where paperId=? and email=?",
                $prow->paperId, $req->email);
            $user->log_activity("Review proposal retracted for {$req->email}", $prow);
        }
        $prow->conf->update_automatic_tags($prow, SearchTerm::ABOUT_REVIEWS);

        // send mail to reviewer
        $notified = false;
        if ($user->conf->time_review_open()) {
            foreach ($rrows as $rrow) {
                if (!($reviewer = $user->conf->user_by_id($rrow->contactId, USER_SLICE))) {
                    continue;
                }
                $rest = [
                    "prow" => $prow, "cc" => "{{REQUESTER}}",
                    "requester_contact" => $user
                ];
                if ($rrow->requestedBy != $user->contactId
                    && ($requester = $user->conf->user_by_id($rrow->requestedBy, USER_SLICE))) {
                    $rest["cc"] .= ", {{OTHERUSER}}";
                    $rest["other_contact"] = $requester;
                }
                HotCRPMailer::send_to($reviewer, "@retractrequest", $rest);
                $notified = true;
            }
        }

        return new JsonResult(["ok" => true, "action" => "retract", "notified" => $notified]);
    }

    /** @param Contact $user
     * @param Qrequest $qreq
     * @param ?PaperInfo $prow
     * @return JsonResult */
    static function undeclinereview($user, $qreq, $prow) {
        $email = trim($qreq->email);
        if ($email === "" || $email === "me") {
            $email = $user->email;
        }

        if (!$prow
            && ($pid = stoi($qreq->p)) > 0
            && strcasecmp($email, $user->email) === 0) {
            $xprow = $user->conf->paper_by_id($pid, $user);
            if ($xprow && $xprow->review_refusals_by_user($user)) {
                $prow = $xprow;
            }
        }
        if (!$prow) {
            return $user->conf->paper_error_json_result($qreq->annex("paper_whynot"));
        }

        // check permissions
        if (!$user->can_manage_reviews($prow)
            && strcasecmp($email, $user->email) !== 0) {
            return JsonResult::make_permission_error("email");
        }

        $refusals = $prow->review_refusals_by_email($email);
        if (empty($refusals)) {
            return JsonResult::make_not_found_error(null, "<0>No reviews declined");
        }

        if (!$user->can_manage_reviews($prow)) {
            $xrefusals = array_filter($refusals, function ($ref) use ($user) {
                return $ref->contactId == $user->contactId;
            });
            if (empty($xrefusals)) {
                return JsonResult::make_not_found_error(null, "<0>No reviews declined");
            } else if (count($xrefusals) !== count($refusals)) {
                return JsonResult::make_permission_error();
            }
        }

        // remove refusal from database
        $user->conf->qe("delete from PaperReviewRefused where paperId=? and email=?",
                $prow->paperId, $email);

        if ($refusals[0]->contactId) {
            $user->log_activity_for($refusals[0]->contactId, "Review undeclined", $prow);
        } else {
            $user->log_activity("Review undeclined for <{$refusals[0]->email}>", $prow);
        }

        return new JsonResult(["ok" => true, "action" => "undecline"]);
    }
}
