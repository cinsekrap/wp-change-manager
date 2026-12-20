<?php

return [
    'request_submitted' => [
        'name' => 'Request Submitted',
        'description' => 'Sent to the requester when they submit a change request.',
        'subject' => 'Request received: {subject}',
        'body' => 'Thank you for submitting your website change request. Our marketing team will review it and be in touch if we need any further information.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'item_count', 'deadline_date'],
    ],

    'status_changed' => [
        'name' => 'Status Changed',
        'description' => 'Sent to the requester when the status of their request changes.',
        'subject' => '{subject}: now {new_status}',
        'body' => 'The status of your request has changed. Here\'s a reminder of what you asked for:',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'old_status', 'new_status', 'rejection_reason'],
    ],

    'request_on_hold' => [
        'name' => 'Request On Hold',
        'description' => 'Sent to the requester when their request is put on hold, including the reason.',
        'subject' => 'On hold: {subject}',
        'body' => 'Your request has been put on hold. We\'ll be in touch if we need anything from you, and you\'ll receive another update as soon as work resumes.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'hold_reason'],
    ],

    'clarification_requested' => [
        'name' => 'Clarification Requested',
        'description' => 'Sent to the requester when the team needs more information, with a link to respond or update the request.',
        'subject' => 'Please reply: we need more information about {subject}',
        'body' => 'We need a little more information before we can progress your request. Please see our question below, then use the button to reply — you can also update your original request if anything needs correcting.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'clarification_message'],
    ],

    'clarification_response' => [
        'name' => 'Clarification Response (to admins)',
        'description' => 'Sent to the assignee (or admin alert address) when a requester responds to a clarification request.',
        'subject' => 'Reply received: {subject}',
        'body' => '{requester_name} has responded to your clarification request. The request has been returned to its previous status — please review the response below.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'requester_name', 'response_comment'],
    ],

    'new_request_alert' => [
        'name' => 'New Request Alert',
        'description' => 'Sent to admins when a new change request is submitted.',
        'subject' => 'New request: {subject} ({site_name})',
        'body' => 'A new request has been submitted and needs your attention.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'requester_name', 'requester_email', 'item_count'],
    ],

    'connector_alert' => [
        'name' => 'WordPress Connection Alert',
        'description' => 'Sent to super admins when something changes with a website\'s WordPress connection: a connection code made, a website disconnected, calls from a new address, or an unusual burst of changes.',
        'subject' => '{site_name}: WordPress connection {event}',
        'body' => 'If you expected this, there is nothing to do. If you didn\'t, check the website\'s settings in ACME Change, and make a new connection code if you think the old one was copied: that stops the old one at once.',
        'placeholders' => ['site_name', 'event', 'detail'],
    ],

    'approval_requested' => [
        'name' => 'Approval Requested',
        'description' => 'Sent to approvers when their approval is needed for a change or access request. Content has its own template below.',
        'subject' => 'Please review: {subject} ({site_name})',
        'body' => 'A website change request has been submitted that requires your approval before our marketing team can begin work on it. Please review the details below and let us know whether you\'re happy for this to go ahead.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name', 'requester_name', 'item_count', 'deadline_date'],
    ],

    'content_approval_requested' => [
        'name' => 'Clinical Approval Requested',
        'description' => 'Sent to a clinician when new content is ready for them to check before it is published.',
        'subject' => 'Please review: {subject}',
        'body' => 'We have written some new content and would like you to check it as a subject matter expert. You have been asked for your clinical expertise, not because of which website it will appear on. Please read the copy and tell us whether it is clinically safe and accurate as written.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name', 'requester_name', 'deadline_date'],
    ],

    'content_approval_requested_again' => [
        'name' => 'Clinical Approval Requested Again (revised copy)',
        'description' => 'Sent instead of Clinical Approval Requested when a clinician is sent copy that has changed since they last saw it. A line saying why they are seeing it again is added below this text: they asked for changes, they approved an earlier version, or a colleague asked for changes.',
        'subject' => 'Revised copy to check: {subject}',
        'body' => 'The copy has been revised since we last sent it to you, so we need you to check this new version. Please read it in full and tell us whether it is clinically safe and accurate as written.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name', 'requester_name', 'deadline_date'],
    ],

    'request_assigned' => [
        'name' => 'Request Assigned',
        'description' => 'Sent to an admin when a change request is assigned to them.',
        'subject' => 'Assigned to you: {subject}',
        'body' => 'This request has been assigned to you. Please review the details below.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'requester_name', 'assignee_name'],
    ],

    'sla_breach_awaiting_approval' => [
        'name' => 'Past SLA: Waiting for Approval',
        'description' => 'Sent once to the requester when their request passes its turnaround time (SLA) while it is still waiting for approval.',
        'subject' => 'Waiting for approval: {subject}',
        'body' => 'Your request has passed our usual turnaround time, but it is still waiting for approval, and we can\'t make the change until it has been approved. If you can, please remind the person who needs to approve it.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'waiting_on', 'asked_on'],
    ],

    'request_chase' => [
        'name' => 'Chase Reminder',
        'description' => 'Sent when a change request has not moved status within the configured chase period.',
        'subject' => 'Needs attention: {subject}',
        'body' => 'This request has been inactive for {stale_hours} hours and needs attention. Please review it and take the appropriate action.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'status', 'stale_hours', 'requester_name', 'requester_email'],
    ],

    'scheduled_today' => [
        'name' => 'Scheduled for Action Today',
        'description' => 'Sent to the assignee on the day a request is scheduled to be actioned.',
        'subject' => 'Do today: {subject}',
        'body' => 'This change request is scheduled to be actioned today. Please make the changes and mark the items done once complete.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'scheduled_date', 'assignee_name'],
    ],

    'approval_overridden' => [
        'name' => 'Approval Overridden',
        'description' => 'Sent to pending approvers when a super-admin overrides the approval gate on a change or access request. Content has its own template below.',
        'subject' => 'No longer needed: your review of {subject}',
        'body' => '{overridden_by} has progressed this change request, so your approval is no longer required. No action is needed from you.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name', 'overridden_by'],
    ],

    'content_approval_overridden' => [
        'name' => 'Clinical Approval Overridden',
        'description' => 'Sent to clinicians who had the copy when a super-admin approves content without waiting for their sign-off.',
        'subject' => 'No longer needed: your review of {subject}',
        'body' => '{overridden_by} has approved {content_title} without your sign-off, so you don\'t need to do anything.',
        'placeholders' => ['subject', 'reference', 'content_title', 'approver_name', 'overridden_by'],
    ],

    'group_approval_satisfied' => [
        'name' => 'Group Approval Satisfied',
        'description' => 'Sent to remaining group members when another member in their group has approved.',
        'subject' => 'No longer needed: your review of {subject}',
        'body' => '{satisfied_by} has approved this request on behalf of your group, so your approval is no longer required. No action is needed from you.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name', 'satisfied_by', 'group_name'],
    ],

    'approval_declined' => [
        'name' => 'Request Declined (to other approvers)',
        'description' => 'Sent to other pending approvers when a request is declined following a rejection.',
        'subject' => 'Declined: {subject}',
        'body' => 'The change request below has been declined following a review by another approver. Your approval is no longer needed and no action is required from you.',
        'placeholders' => ['subject', 'reference', 'site_name', 'page_title', 'approver_name'],
    ],

    'training_requested' => [
        'name' => 'Training Requested',
        'description' => 'Sent to the access recipient when an approved access request needs training to be completed.',
        'subject' => 'Please watch the training: {cpt_name} on {site_name}',
        'body' => 'Your request for access has been approved. Before we can set up your access, please watch the short training video below. Once you\'ve watched it and feel confident, use the confirmation link to let us know.',
        'placeholders' => ['subject', 'reference', 'site_name', 'cpt_name', 'recipient_name', 'requester_name', 'training_url', 'confirm_url'],
    ],

    'training_confirmed' => [
        'name' => 'Training Confirmed',
        'description' => 'Sent to the assignee (or admin alert address) when an access recipient confirms they have completed training.',
        'subject' => 'Ready to set up access: {subject}',
        'body' => '{recipient_name} has confirmed they\'ve watched the training video and feel competent. The request is ready for access to be granted.',
        'placeholders' => ['subject', 'reference', 'site_name', 'cpt_name', 'recipient_name', 'recipient_email', 'confirmed_at'],
    ],

    'access_granted' => [
        'name' => 'Access Granted',
        'description' => 'Sent to the access recipient when their access request is completed.',
        'subject' => 'Your access is ready: {cpt_name} on {site_name}',
        'body' => 'Good news — your access has been set up. You can now log in to {site_name} and manage {cpt_name} yourself. Thank you for completing the training.',
        'placeholders' => ['subject', 'reference', 'site_name', 'cpt_name', 'recipient_name'],
    ],

    'bug_received' => [
        'name' => 'Bug Report Received',
        'description' => 'Sent to the person who reported a bug, when they send it.',
        'subject' => 'Fault report received: {subject}',
        'body' => 'Thanks for reporting this. We\'ll look into it and try to make it happen ourselves, and we\'ll email you when we know more. If we need anything else from you, we\'ll ask.',
        'placeholders' => ['subject', 'reference', 'site_name'],
    ],

    'idea_received' => [
        'name' => 'Idea Received',
        'description' => 'Sent to the person who suggested an idea for a website, when they send it.',
        'subject' => 'Idea received: {subject}',
        'body' => 'Thanks for sending this. We\'ll consider it alongside our other plans for the site and email you once we\'ve decided whether to go ahead.',
        'placeholders' => ['subject', 'reference', 'site_name'],
    ],

    'content_suggestion_received' => [
        'name' => 'Content Suggestion Received',
        'description' => 'Sent to the person who suggested new content, when they submit it.',
        'subject' => 'Suggestion received: {subject}',
        'body' => 'Thanks for suggesting this. A content designer will read it and work out what it needs. Nothing is committed until it has been agreed — we\'ll email you as it moves forward.',
        'placeholders' => ['subject', 'reference', 'site_name', 'content_type'],
    ],

    'blog_post_received' => [
        'name' => 'Blog Post Received',
        'description' => 'Sent to the person who submitted a blog post, when they send it.',
        'subject' => 'Blog post received: {subject}',
        'body' => 'Thanks for sending your post. A content designer will read it, tidy it up if it needs it, and publish it on the blog. We\'ll email you as it moves forward.',
        'placeholders' => ['subject', 'reference', 'site_name'],
    ],

    'content_revision_needed' => [
        'name' => 'Content Revision Needed',
        'description' => 'Sent to the content designer when a clinician asks for changes to the copy. Carries their notes.',
        'subject' => 'Changes asked for: {content_title}',
        'body' => '{approver_name} has read the copy and asked for changes. Their notes are below. Revise the draft and send it for approval again when it is ready.',
        'placeholders' => ['subject', 'reference', 'approver_name', 'content_title'],
    ],

    'content_changes_asked' => [
        'name' => 'Changes Asked For (to other clinicians)',
        'description' => 'Sent to the other clinicians who had the copy when one of them asks for changes. Their link stops working until the revised copy is sent to them.',
        'subject' => 'Changes asked for: {subject} — nothing to do yet',
        'body' => '{colleague_name} has asked for changes to {content_title}. You don\'t need to do anything now; we\'ll send you the revised copy.',
        'placeholders' => ['subject', 'reference', 'content_title', 'approver_name', 'colleague_name'],
    ],

    'content_approved_by_colleague' => [
        'name' => 'Approved by a Colleague (to other clinicians)',
        'description' => 'Sent to the other clinicians who had the copy when one of them approves it. Only one approval is needed, so their link stops working.',
        'subject' => 'No longer needed: {subject}',
        'body' => '{colleague_name} has checked and signed off {content_title}, so we don\'t need you to. Thank you — there\'s nothing more to do.',
        'placeholders' => ['subject', 'reference', 'content_title', 'approver_name', 'colleague_name'],
    ],

    'content_published' => [
        'name' => 'Content Published',
        'description' => 'Sent to the suggester when their content goes live, listing every site it was published to.',
        'subject' => 'Now live: {subject}',
        'body' => 'Your content is live. Thank you for suggesting it — here is where you can find it.',
        'placeholders' => ['subject', 'reference', 'site_name', 'content_type', 'site_titles'],
    ],

    'watch_confirmation' => [
        'name' => 'Watch Confirmation',
        'description' => 'Sent when someone asks to follow a content suggestion, to confirm the address is theirs.',
        'subject' => 'Please confirm: updates about {public_title}',
        'body' => 'Someone asked for updates about this content suggestion using this email address. Confirm below and we will let you know when it moves forward. Nothing will be sent unless you confirm.',
        'placeholders' => ['reference', 'public_title'],
    ],
];
