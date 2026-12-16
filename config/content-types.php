<?php

/**
 * The kinds of job a piece of content does, and the page type each one lands on.
 *
 * Which page type each kind is written into is set on the page type itself, under
 * Configuration, because that is the half that changes.
 *
 * These are deliberately phrased as the job the content does for the reader, not as
 * CMS templates — asking "what type of content is this?" is what the content lane
 * exists to get away from. Several jobs legitimately share one page type: our users
 * already ask for "a need page" without always meaning the same thing, and the point
 * of this list is to bridge that gap.
 *
 * `tag` is the page type, and is what reporting groups by. Keep the keys stable —
 * they are stored on change_requests.content_type.
 */

return [
    'situation_support' => [
        'label' => 'Explains a situation and what support exists',
        'help' => "Someone is dealing with something and needs to know what help is out there — including support we don't provide ourselves.",
        'tag' => 'Need',
    ],
    'appointment_prep' => [
        'label' => 'Helps someone prepare for an appointment',
        'help' => 'What to expect, what to bring, what happens on the day.',
        'tag' => 'Need',
    ],
    'referral_self' => [
        'label' => 'Helps someone get ready to make a referral',
        'help' => 'For members of the public referring themselves or someone they care for.',
        'tag' => 'Self help',
    ],
    'task_walkthrough' => [
        'label' => 'Walks someone through a task',
        'help' => 'Booking something, filling something in, finding the right team.',
        'tag' => 'Self help',
    ],
    'professional_prep' => [
        'label' => 'Helps professionals get ready',
        'help' => 'Referral criteria, forms and process for GPs and other referrers.',
        'tag' => 'Professional',
    ],
    'service_explainer' => [
        'label' => 'Explains a service and how it works',
        'help' => "What it does, who it's for, and how someone gets it.",
        'tag' => 'Service',
    ],
    'announcement' => [
        'label' => 'Tells people about something happening',
        'help' => 'An event, or a service opening, moving or closing.',
        'tag' => 'Latest',
    ],
    'campaign' => [
        'label' => 'Promotes something topical or seasonal',
        'help' => 'An awareness week, a seasonal push, a national campaign.',
        'tag' => 'Latest',
    ],
    'governance' => [
        'label' => "Something we're required to publish",
        'help' => 'Legal, clinical or compliance information.',
        'tag' => 'Governance',
        // "This is a Governance" doesn't read; these names predate the sentence frame.
        'tag_article' => '',
    ],
    // Not a job the requester picks from this list: it comes from "Submit a blog
    // post" at step 2, and arrives as the finished post rather than a brief.
    'blog_post' => [
        'label' => 'A blog post',
        'help' => 'A post for the website\'s blog, written by the person who sent it.',
        'tag' => 'Blog',
        'wizard' => false,
    ],
];
