<?php
// cap_reviewaccept.php -- HotCRP review-acceptor capability management
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

class ReviewAccept_Capability {
    /** @param Conf $conf
     * @param int $rrowid
     * @return ?TokenInfo */
    static function find_by_review_id($conf, $rrowid) {
        if ($rrowid <= 0) {
            return null;
        }
        $result = $conf->qe("select * from Capability where salt>=? and salt<?",
            "hcra{$rrowid}@", "hcra{$rrowid}~");
        $tok = null;
        while (($xtok = TokenInfo::fetch($result, $conf, false, "TokenInfo"))) {
            if ($xtok->capabilityType === TokenInfo::REVIEWACCEPT
                && $xtok->reviewId === $rrowid
                && (!$tok || $xtok->is_active()))
                $tok = $xtok;
        }
        Dbl::free($result);
        return $tok && $tok->stored() ? $tok : null;
    }

    /** @param ReviewInfo $rrow
     * @param bool $create
     * @return ?TokenInfo */
    static function make($rrow, $create = false) {
        $tok = self::find_by_review_id($rrow->conf, $rrow->reviewId);
        if ($tok && !$tok->is_active()) {
            $tok = null;
        }
        if (!$tok && $create && $rrow->reviewId > 0) {
            $tok = (new TokenInfo($rrow->conf, TokenInfo::REVIEWACCEPT))
                ->set_review($rrow)
                ->set_user_id($rrow->contactId)
                ->set_invalid_in(3888000 /* 45 days */)
                ->set_expires_in(5184000 /* 60 days */)
                ->set_token_pattern("hcra{$rrow->reviewId}[16]")
                ->insert();
        }
        return $tok && $tok->stored() ? $tok : null;
    }

    /** Limit review-accept links for a review that has been removed, rather
     * than declined, to one more day, and stop their use from extending them.
     * @param Conf $conf
     * @param int $rrowid */
    static function limit_for_removed_review($conf, $rrowid) {
        $t = Conf::$now + 86400;
        $result = $conf->qe("select * from Capability where salt>=? and salt<? and capabilityType=? and reviewId=?",
            "hcra{$rrowid}@", "hcra{$rrowid}~", TokenInfo::REVIEWACCEPT, $rrowid);
        $toks = [];
        while (($tok = TokenInfo::fetch($result, $conf, false, "TokenInfo"))) {
            $toks[] = $tok;
        }
        Dbl::free($result);
        foreach ($toks as $tok) {
            if ($tok->timeInvalid === 0 || $tok->timeInvalid > $t) {
                $tok->set_invalid_at($t);
            }
            if ($tok->timeExpires === 0 || $tok->timeExpires > $t) {
                $tok->set_expires_at($t);
            }
            $tok->change_data("removed", true)->update();
        }
    }

    static function apply_review_acceptor(Contact $user, $uf) {
        $rrowid = (int) $uf->match_data[1];
        if (($tok = TokenInfo::find($uf->name, $user->conf))
            && $tok->capabilityType === TokenInfo::REVIEWACCEPT
            && $tok->is_active()) {
            // the link lends its reviewer’s role only to holders without a
            // conflict on the submission
            if ($user->contactId > 0
                && $user->contactId !== $tok->contactId
                && ($prow = $user->conf->paper_by_id($tok->paperId, $user))
                && $prow->has_conflict($user)) {
                $user->conf->feedback_msg([
                    MessageItem::error("<0>This review link can’t be used with your account"),
                    MessageItem::inform("<0>Your {$user->email} account has a conflict with #{$tok->paperId}. If the review was meant for a different account, sign out and follow the link again.")
                ]);
                return;
            }
            $user->set_capability("@ra{$tok->paperId}", $tok->contactId);
            $user->set_default_cap_param($uf->name, true);
            if ($tok->timeUsed === 0) {
                $user->conf->qe("update Capability set timeInvalid=? where salt>=? and salt<? and salt!=? and (timeInvalid=0 or timeInvalid>?)",
                    Conf::$now, "hcra{$rrowid}@", "hcra{$rrowid}~", $uf->name, Conf::$now);
            }
            $tok->update_use();
            if (!$tok->data("removed")) {
                $tok->extend_validity(10368000) /* 120 days */
                    ->extend_expiry(15552000); /* 180 days */
            }
            $tok->update();
            return;
        }
        // Token not found, but users often follow links after they expire.
        // Do not report an error if the logged-in user corresponds to the review.
        $rrow = $refused = null;
        if ($user->contactId) {
            $result = $user->conf->qe("select * from PaperReview where reviewId=?", $rrowid);
            $rrow = ReviewInfo::fetch($result, null, $user->conf);
            Dbl::free($result);
        }
        if (!$rrow && $user->contactId) {
            $result = $user->conf->qe("select * from PaperReviewRefused where refusedReviewId=? order by timeRefused desc limit 1", $rrowid);
            $refused = ReviewRefusalInfo::fetch($result, $user->conf);
            Dbl::free($result);
        }
        if ((!$rrow || $rrow->contactId !== $user->contactId)
            && (!$refused || $refused->contactId !== $user->contactId)) {
            $t = "<5>The review link you followed to get here is invalid or expired.";
            if (!$user->contactId) {
                $t .= " " . $user->conf->hotlink("Sign in to the site", "signin") . " to view or edit your reviews.";
            }
            $user->conf->feedback_msg([
                MessageItem::error("<0>Bad review link"),
                MessageItem::inform($t)
            ]);
        }
    }
}
