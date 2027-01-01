# Changelog

All notable changes to ACME Change.

This file is the source for GitHub release notes: when `config/version.php` is bumped on
`main`, the release workflow publishes the topmost section below as the release body and
appends the zipball SHA-256 the in-app updater verifies. Add the new section in the same
pull request as the version bump.

## 3.3.4

### Improvements
- Various dependency and maintenance updates

## 3.3.3

### Improvements
- Various dependency and maintenance updates

## 3.3.2

### Improvements
- Various dependency and maintenance updates. This release includes a security-related dependency update, so we recommend updating promptly.

## 3.3.1

### Improvements
- Various dependency and maintenance updates. This release includes a security-related dependency update, so we recommend updating promptly.

## 3.3.0

### Improvements
- **A clearer path to asking for a new guide.** When you choose Services while asking to fix or update a page, a note now explains that a new self-help or "before you refer" guide needs to be asked for as a new page. "Add something new instead" switches you to that option and keeps the website you picked.
- Various dependency and maintenance updates. This release includes a security-related dependency update, so we recommend updating promptly.

## 3.2.3

### Improvements
- Various dependency and maintenance updates. This release includes a security-related dependency update, so we recommend updating promptly.

## 3.2.2

### Improvements
- **Reorder questions, answers and links by dragging.** On a content draft, drag any entry in a repeating section, such as questions and answers or useful links, by its numbered handle, or use Move up and Move down. The draft saves in the new order, and the text the clinician approves follows it.

## 3.2.1

### Improvements
- Various dependency and maintenance updates

## 3.2.0

### ⚙️ After updating
- **Check your content types.** Go to Configuration › Content types. Each type now has the sections from your websites' theme, replacing any set up by hand.
- **Switch off types you don't use.** Types the theme doesn't have, such as News Articles and Vacancies, haven't been changed. Switch them off if your websites don't use them, and make sure "A blog post" is ticked on the type your blog posts use.

### Features
- **Content types from your websites' theme.** Pages, Services, Professional Services, Needs, Self-Help Guides, Case Studies, Latest, Stories, Locations, Events, People and Webinars are all set up, each with the sections its pages actually have. People describe their changes section by section, instead of in one block of text. Pages already in a website's list are sorted into the right type straight away.

### Improvements
- **Drafts keep their sections.** A content draft already underway keeps the sections it was started in, even when its content type's sections change, so nothing in it moves. New drafts use the current sections.
- **Changes can only be made to pages in the website's list.** The "Can't find it? Paste the page address" option has gone, so every change is to a page from the list. If a page is missing, press "Refresh Sitemap" for that website under Configuration › Sites.

## 3.1.2

This update includes a security-related dependency update, so we recommend installing it promptly.

### Improvements
- Various dependency and maintenance updates

## 3.1.1

This release fixes blog posts and includes everything from 3.1.0, so the list below is complete if you're updating from 3.0.

### ⚙️ After updating (skip if you did these for 3.1.0)
- **Tick the sites that have a blog.** Go to Configuration › Sites, edit each site with a blog, and tick "Has a blog". "Submit a blog post" only appears for those sites.
- **Choose the content type your blog posts use.** Go to Configuration › Content types, edit the one your blogs use, and tick "A blog post" under "Used for new content". On sites without a content designer, blog posts are written into that type's fields. Until one is chosen, people are asked to pick a type themselves.

### Features
- **Submit a blog post.** Sites with a blog now offer "Submit a blog post". On sites with a content designer, people send the finished post (a title, the post, and any pictures or a document) and it goes straight into the content design queue. It needs no clinical sign-off: the content designer can publish it once it's ready, or send it to a clinician if they want a second opinion. On sites without a content designer, it's sent as a new page with the usual checks and approvers.
- **"Blog post received" email.** People who send a blog post get their own confirmation email, which you can edit under Configuration › Notifications and SLA › Email templates.

### Improvements
- **A clearer choice after picking a website.** The options are now "Fix or update a page", "Add something new" and "Report something that's broken", each with examples. Wrong or out-of-date information on a page now goes through the usual checks and approval instead of being reported as a fault. Ideas have moved to a "Suggest an improvement" link below the options.
- **A quick check before reporting a fault.** Choosing "Report something that's broken" first asks whether it's the information on the page that's wrong. If it is, you're taken to fixing the page instead.
- People reporting a problem now see "fault report" rather than "bug report", on screen and in their emails.

### Bug Fixes
- Blog posts can now be published without clinical sign-off. In 3.1.0 they couldn't be marked Live unless approval was overridden.

## 3.1.0

### ⚙️ After updating
- **Tick the sites that have a blog.** Go to Configuration › Sites, edit each site with a blog, and tick "Has a blog". "Submit a blog post" only appears for those sites.
- **Choose the content type your blog posts use.** Go to Configuration › Content types, edit the one your blogs use, and tick "A blog post" under "Used for new content". On sites without a content designer, blog posts are written into that type's fields. Until one is chosen, people are asked to pick a type themselves.

### Features
- **Submit a blog post.** Sites with a blog now offer "Submit a blog post". On sites with a content designer, people send the finished post (a title, the post, and any pictures or a document) and it goes straight into the content design queue, with no approval. On sites without one, it's sent as a new page with the usual checks and approvers.
- **"Blog post received" email.** People who send a blog post get their own confirmation email, which you can edit under Configuration › Notifications and SLA › Email templates.

### Improvements
- **A clearer choice after picking a website.** The options are now "Fix or update a page", "Add something new" and "Report something that's broken", each with examples. Wrong or out-of-date information on a page now goes through the usual checks and approval instead of being reported as a fault. Ideas have moved to a "Suggest an improvement" link below the options.
- **A quick check before reporting a fault.** Choosing "Report something that's broken" first asks whether it's the information on the page that's wrong. If it is, you're taken to fixing the page instead.
- People reporting a problem now see "fault report" rather than "bug report", on screen and in their emails.

## 3.0.10

### Improvements
- Various dependency and maintenance updates

## 3.0.9

### Improvements
- Various dependency and maintenance updates

## 3.0.8

### Improvements
- Various dependency and maintenance updates

## 3.0.7

### ⚙️ After updating
- **Tick the sites that have a content designer.** Go to Configuration › Sites, edit each site that has one, and tick "Has a content designer". Until you do, "Something new" on every site asks people to write the page's copy themselves instead of a brief for the content designer.

### Features
- **New pages for sites without a content designer.** On those sites, "Something new" asks for the kind of page, its title and its copy, and sends it as a change request with the usual turnaround and site approvers. Sites with a content designer keep the brief.

## 3.0.6

### Bug Fixes
- Choosing Change on a documents section and uploading a new file no longer fails at the final step.

## 3.0.5

### Improvements
- Various dependency and maintenance updates. This release includes security-related hardening in a bundled HTTP library, so we recommend updating promptly.

## 3.0.4

### Improvements
- Various dependency and maintenance updates. This release includes a security-related fix in a bundled HTTP library, so we recommend updating promptly.

## 3.0.3

### Improvements
- Various dependency and maintenance updates

## 3.0.2

### Improvements
- Various dependency and maintenance updates

## 3.0.1

### Improvements
- Various dependency and maintenance updates

## 3.0.0

### A new look
ACME Change has a calmer, lighter look on every screen. Status reads the same everywhere in three colours: amber when a request is with you, blue while it waits on someone else, and teal when it's done. The people on a request are shown by their initials.

### Improvements
- **The request page is a workspace.** The title and status lead, where it is shows as one bar, and the facts that matter (turnaround, deadline, clinical sign-off, the copy) sit in one strip. The work and its history are on tabs, with the people, approvals and details beside them.
- **Change status in one click.** "Change status" opens a menu and most statuses apply straight away. Those that need a reason or a date, such as closing a request, putting it on hold or scheduling it, ask for it first. The menu says who will be emailed before you pick.
- On approvals, Resend email and Remove are buttons, and recording an answer on someone's behalf sits behind "Record their answer".
- **The requests list leads with titles.** Each row shows what the request is, with its reference, site and requester underneath, a tile for its type and the owner's initials.
- **The dashboard puts the work first:** your overdue and assigned counts, then Needs attention beside the content pipeline, then Reporting with its date range.
- **The clinical sign-off page shows the copy as a document,** with Sign off and Ask for changes in a bar that stays in reach while reading.
- **The request form** shows six named steps in place of the progress bar, and bigger choices for what you're working on.

### Bug Fixes
- Bug reports and ideas in the dashboard's Needs attention list are shown by their summary, not as "Bug report" or "Idea".

## 2.6.0

### ⚙️ After updating
- Content now needs one clinician's sign-off. Where a clinician has already signed off the current copy of a request that is still out for sign-off, the other clinicians' links stop working. Those requests show who signed off; move them to Approved when you're ready.
- If you've edited the "Clinical Approval Requested" email template, reset it in the template editor to pick up the new wording.

### Improvements
- Content needs one clinician's sign-off: the first to answer decides. If they sign off, the copy is approved; if they ask for changes, it goes back to the content designer. Everyone else who was asked is emailed to say they're no longer needed.
- Clinicians are asked as subject matter experts. The email names their area of expertise and no longer lists the website, and the page says which website the content appears on isn't part of what they're checking.
- The clinician's page is now "Clinical sign-off". It explains that signing off records their name against the exact wording, and that we're not asking about style, tone or wording.

## 2.5.1

### Bug Fixes
- Finishes the 2.5.0 update, which stopped part way with an error. Until this update is installed, parts of 2.5.0 may not work, such as submitting a new request.
- Updates now always complete their remaining steps and record what happened, even if one step goes wrong.

### Also in this update (from 2.5.0)
2.5.0's notes didn't reach the "What's new" window, so here they are:
- **Report a bug or suggest an idea.** The request form has a third choice, "Something's not working, or an idea", with its own questions for each, including where it happens and a screenshot. Neither needs approval or has a turnaround time. They have their own statuses (Investigating, Confirmed, Planned and In Development) and read Fixed or Released when done. A bug can be closed as Can't Reproduce, Working as Intended or Duplicate, and an idea as Not Planned; each needs a reason, which is emailed to the person who sent it.
- Check questions have a new "Bugs and ideas" category. Existing questions aren't asked on bug reports or ideas; add any you want under Configuration › Check questions.
- A request's history shows things in the order they happened.
- The "Ask a clinical approver" list is sorted by area of expertise, with the area shown first.
- Only the newest 10 update backups are kept; older ones are deleted overnight. Download any you want to keep from Settings › Updates first.
- Revised copy can be sent back to approvers on older content requests that had been let through by an override, or approved before any copy was written.

## 2.5.0

### ⚙️ After updating
- Only the newest 10 update backups are now kept. The first overnight clean-up after updating deletes any older ones, so download any you want to keep from Settings › Updates first.
- Check questions have a new "Bugs and ideas" category. Existing questions aren't asked on bug reports or ideas; add any you want under Configuration › Check questions.

### Features
- Report a bug or suggest an idea. The request form has a third choice, "Something's not working, or an idea", with its own questions for each, including where it happens and a screenshot. Neither needs approval or has a turnaround time. They have their own statuses (Investigating, Confirmed, Planned and In Development) and read Fixed or Released when done. A bug can be closed as Can't Reproduce, Working as Intended or Duplicate, and an idea as Not Planned; each needs a reason, which is emailed to the person who sent it.

### Improvements
- A request's history shows things in the order they happened, rather than grouping notes, status changes and emails made at the same moment.
- The "Ask a clinical approver" list is sorted by area of expertise, with the area shown first.

### Bug Fixes
- Revised copy can be sent back to approvers on older content requests that had been let through by an override, or approved before any copy was written.

## 2.4.0

### ⚙️ After updating
- Requesters are now emailed when their request passes its turnaround time while still waiting for approval. The first run after updating will email everyone whose request is already in that state, once each.

### Features
- Requesters are emailed once if their request passes its turnaround time while it is still waiting for approval, so they can remind whoever needs to approve it.
- When revised copy goes back for clinical approval, clinicians who saw an earlier version get a "Revised copy to check" email that says why they're seeing it again: they asked for changes (with what they said), they approved an earlier version, or a colleague asked for changes. It has its own template in the template editor.

### Improvements
- The "Ask a clinical approver" list shows each clinician's areas of expertise rather than their job title.

### Bug Fixes
- Update Status no longer does nothing on a request that was once Scheduled and has since moved on.

## 2.3.0

### Features
- Site health checks. Every active site is checked each morning: its homepage and a rotating sample of its pages are loaded, looking for errors, timeouts and WordPress's critical error, database and maintenance pages. A site with a failing page shows as Problem, and as Failing if it still fails an hour later; it clears itself once everything loads. See it on the Sites list, on each site's health page (with Check now), and at the top of the dashboard's Needs attention.
- Sitemap pages that return "page not found" are listed on the site's health page without counting against the site, so out-of-date sitemaps don't raise false alarms.
- SSL certificates that expire within 14 days show as a warning.

### Also in this update (from 2.2.0)
If you're updating straight from an earlier version, 2.2.0 also brings:
- Funding approval removed: content goes from Sized Up straight to Being Written.
- Content needs clinical sign-off on its current copy before it can be Approved, Scheduled or Live, and clinicians now ask for changes rather than rejecting. Content that is done shows as Live.
- Approvers are emailed once, show when they were asked, and can be sent a reminder. A request's history keeps every approval decision.
- A dashboard Needs attention list and Content pipeline, and a requests list that shows open requests by default with quick filters and a short description of each request.
- Content requests show their stage and what to do next, and the brief can be edited after creation.
- A clearer request form that says what's missing, works from the keyboard, keeps progress on reload and accepts a pasted page address.
- Check questions can be set to apply to change requests, new content, or both. Existing questions apply to change requests only, so review them under Configuration › Check questions.
- Chase reminders now run automatically when switched on.

## 2.2.0

### ⚙️ After updating
- Check questions now say which requests they apply to. Every existing question has been set to change requests, so people suggesting new content are no longer asked them. Review them under Configuration › Check questions if any should be asked for new content too.
- Emails have new subjects and wording. Any email template you have customised keeps your version; reset it in the template editor to pick up the new wording.

### Features
- The dashboard has a Needs attention list (unassigned, overdue, waiting on an approver for more than three working days, requester replied) and a Content pipeline, each linking to the matching requests.
- Content requests show their stage and what to do next, with a summary of the brief beside the draft, live word counts and an overall reading age. The brief can now be edited after the request is created.
- Pending approvers show when they were asked and can be sent a reminder with Resend email.
- A request's history keeps every approval decision, round by round, including who approved each version of the copy, even after it changes.
- The request form keeps what has been entered if the page is reloaded, lets people paste the page address when it isn't in the list, and links to the page so the current wording is easy to copy.
- The requests list marks content and access requests with an icon and says what each request is about.

### Improvements
- Funding approval has been removed. Content goes from Sized Up straight to Being Written, and estimated hours are no longer recorded. Content that was awaiting funding is back at Sized Up.
- Content can only be marked Approved, Scheduled or Live once a clinician has signed off its current copy, or a super admin has overridden the check.
- Adding an approver emails them straight away. Send for approval only emails approvers who haven't had the current version, so nobody gets the same request twice.
- Clinicians reviewing content now ask for changes rather than rejecting it, and the copy goes back to the content designer with their notes. Their colleagues are told a revision is on its way. Content that is done now shows as Live.
- The requests list shows open requests by default, with Show closed for the rest, and has Type, Mine, Unassigned, Overdue and With approvers filters. Search also finds content by its title.
- Bulk status changes email requesters as single changes do, and only offer statuses that fit every selected request.
- The SLA shows as a due date beside the status, and as paused while waiting on the requester, on hold or scheduled. Content no longer has an SLA countdown.
- A request no longer closes itself as done when every item is marked not done.
- Emails name the request in their subject and use the same status names as the app. Clinical approval requests have their own template.
- The request form says what is missing instead of greying out Next, works fully from the keyboard, shows upload progress, and no longer makes everyone wait while a site loads.
- Check questions can be set to apply to change requests, new content, or both.
- Tidier public pages on phones, a single Notify me button per suggestion, and suggestion searches that include content already live.
- The requests table fits on a laptop screen without scrolling sideways, even with long names.

### Bug Fixes
- Chase reminders weren't being sent even when switched on. They now run every hour through the working day.
- Content with mixed clinical decisions could get stuck, with the copy locked and the clinician who asked for changes never asked again.
- Recording a clinician's approval in the admin now moves content on to Approved.
- All Requests no longer jumps back to My Requests.
- A slow or failing website no longer stops the request form when its pages are already known.
- Attachments stay with the right change when another change is removed from the request form.
- Approver notes and history for content now name the approver.
- Various other fixes and maintenance updates.

## 2.1.8

### Improvements
- Various dependency and maintenance updates

## 2.1.7

### Improvements
- Various dependency and maintenance updates

## 2.1.6

### Improvements
- Various dependency and maintenance updates

## 2.1.5

### Improvements
- Various dependency and maintenance updates

## 2.1.4

### Improvements
- Various dependency and maintenance updates

## 2.1.3

### Improvements
- Various dependency and maintenance updates

## 2.1.2

### Improvements
- On the Create content form, "The copy" is now **Existing wording to work from**, part of the brief. Use it for a summary or wording pasted from old content. It's shown on the Brief tab, and the draft copy starts empty.
- Wording already entered this way on earlier content has moved to the Brief tab too. Where it may have become the draft (content already being written, or sent for clinical approval), it has been left where it is.

## 2.1.1

### Bug Fixes
- Draft copy entered when creating content didn't appear on the request page for some content types, and saving the draft could clear it. It now opens in the first text field, with a note to move each part into the field it belongs in.
- Files sent with a content suggestion now appear on the Brief tab, alongside the rest of the brief.

### Improvements
- Updated to work with PHP 8.5.

## 2.1.0

ACME Change has a new look: a neutral design with a single teal accent, replacing the previous brand colours.

### Improvements
- **A neutral design.** Calm greys throughout, with teal kept for the things you can act on (buttons, the page you're on, links), so what needs attention stands out. Status colours mean what they always have.
- **A clearer typeface**, easier to read at small sizes.
- **Buttons look like buttons.** They're no longer the same pill shape as status labels.
- **A calmer dashboard.** Charts use one colour pair, submitted and completed, instead of five unrelated colours. Numbers are only coloured when the colour means something.
- **Request lists are easier to scan.** "Normal" priority no longer stands out, so High and Urgent do, and "Approved" and "Trained" each have a distinct colour.
- **One export button on the Requests page.** Export CSV now exports exactly what your filters are showing.
- Links are underlined, so they can be recognised without relying on colour.
- Emails use the new design.

### Bug Fixes
- The progress tracker in status-change emails showed solid blocks instead of thin lines between steps.
- Bullet points and headings were missing from the "What's new" notes shown after an update.
- On short public pages, the footer floated partway up the screen instead of sitting at the bottom.
- Drop-down menus looked different from one another depending on the screen.

## 2.0.7

### Improvements
- Various dependency and maintenance updates.

## 2.0.6

### Improvements
- Various dependency and maintenance updates.

## 2.0.5

### Improvements
- Various dependency and maintenance updates.

## 2.0.4

### Improvements
- Various dependency and maintenance updates.

## 2.0.3

### Bug Fixes
- **Attaching a file to a content brief now shows what is happening.** Each file shows
  "Uploading…" until it lands, and a file the tool will not take says why — too large, or
  a type that is not accepted — instead of a bare "could not be uploaded".

## 2.0.2

### Improvements
- Various dependency and maintenance updates.

## 2.0.1

### Improvements
- Various dependency and maintenance updates.

## 2.0.0

ACME Change now handles two kinds of ask: changing a page that already exists, and writing
content that does not exist yet. The admin has been rebuilt around that.

### Features
- **Content requests.** Anyone can now ask for new content as well as a change. They answer a
  short brief — what it should achieve, who it is for, what someone should know or do
  afterwards — instead of describing edits to a page nobody has written.
- **Content designers can start their own work.** Content the team decides to write itself no
  longer needs a requester, or a site, to exist against.
- **Clinical approval is tied to the exact words approved.** A clinician signs off the copy
  they actually read; editing it afterwards voids the sign-off, so nothing reaches a page
  carrying approval for something else. Approved copy stays locked until it is deliberately
  unlocked.
- **A managed list of clinical approvers**, with each person's role and areas of expertise, so
  the right clinician is asked rather than whoever was typed in last time.
- **Estimated hours and funding approval.** A designer records how long a piece will take, and
  hours go to a funding approver as a batch with enough detail to decide. Estimates are never
  shown to requesters.
- **Drafts follow the structure of the page they become.** Copy is written into the fields the
  page type actually has, with repeatable groups where a page needs several — a set of
  questions and answers, for example. Page types with no structure set keep the single copy box.
- **A public queue of suggested content**, so people can see what has already been asked for and
  add themselves as a watcher instead of asking again.
- **Reading age checks on copy written in the tool**, matching the checks already applied to copy
  we are asked to change.
- **Reports is now the Dashboard**, and reports on the two lanes separately — including the real
  wait time for content.

### Improvements
- The admin has one visual language: one button, one card, one field, one list layout and one
  form layout across every screen.
- A request page is split into the work, the brief and the history, so what you came to do is
  what you see first.
- Configuration is grouped by subject rather than by who is allowed to change it.
- Notes and requests for clarification are written in the same place, with a choice of whether
  the requester sees them.
- Copy a clinician cannot approve now goes back to the designer to revise, with the feedback,
  rather than being declined outright.
- Each lane offers only the statuses that apply to it, and a blocked status says what it is
  waiting for.
- The suggestions queue moved to the footer, and the request flow points people at it.
- Various security and maintenance updates.

### Bug Fixes
- Content requests could be rejected on submission for carrying no change items.
- Approvers could be asked to approve a request that was already closed.
- Content that had been published still appeared on the suggestions list.
- Attachments on a brief were unreachable, and are now purged on schedule once a request closes.
- A status read "Approved (approvals required)".

## 1.11.4

### Improvements
- Various dependency and maintenance updates.

## 1.11.3

### Improvements
- Various dependency and maintenance updates.

## 1.11.2

### Improvements
- Various dependency and maintenance updates.

## 1.11.1

### Improvements
- Various dependency and maintenance updates.

## 1.11.0

### Improvements
- More reliable in-app updates — new releases are now packaged, checksummed and published automatically, so each update is verified end to end before it goes live.
- Various dependency and maintenance updates.

## 1.10.0

### Bug Fixes
- Email log: removed the Type column so the View action stays visible — the table no longer overflows off-screen.

### Improvements
- Various security and maintenance updates.

## 1.9.0

### Features

- **Put requests on hold** — a new "On Hold" status with a required reason. The requester is automatically emailed the reason, and the request's turnaround targets (SLA) and any requested deadline are paused while it's on hold. The clock picks up exactly where it left off when work resumes.
- **Request clarification from requesters** — ask the requester a question directly from any active request. They receive an email with a secure link where they can reply with a comment or update the wording of their original request — no login needed. While you wait, the request sits in a new "Awaiting User" status with the SLA paused; as soon as they respond, it returns to its previous status and the assignee (or alert address) is notified.

### Improvements

- Both new emails are fully customisable in the email template editor, with live previews.
- The public tracking page now explains the on-hold and awaiting-response states, shows the hold reason or question asked, and offers a "Respond to This Request" button when the team is waiting on you.
- Requests that are on hold or awaiting a requester response are excluded from automated chase reminders.

## 1.8.3


### Features
- **Reports (preview)** — a new Reports tab with management reporting: request volumes, average completion times, SLA performance, breakdowns by site and content type, approval response times and access-request training turnaround, all filterable by date range. It's badged "v2 preview" while we gather feedback — the existing dashboard is unchanged.

### Improvements
- **Confirmation prompts reworked** — all "Are you sure?" browser pop-ups have been replaced with confirmations shown in the page, and status messages now appear as notifications rather than pop-up alerts. Browsers quietly suppress the old-style pop-ups on background tabs, which could make buttons appear to do nothing.
- File uploads that are rejected by the server (for example, an unsupported file type) now show the reason next to the upload field instead of failing silently.
- Various security and maintenance updates.

## 1.8.2


### Bug Fixes
- **Admin dashboard error after 1.8.1** — fixed a crash that could take down the admin dashboard once scheduled tasks began running. The scheduler status check is now robust: if the heartbeat data is ever missing or unreadable, the dashboard shows the "not running" warning instead of an error page.

### Improvements
- Dependency updates are now locked to the PHP version available on the server, preventing scheduled tasks from silently breaking after an update.

## 1.8.1


### Features
- **Scheduler status on the dashboard** — the admin dashboard now shows whether scheduled tasks are running: a green "Scheduler running" indicator when all is well, and a clear warning with the time of the last successful run if they've stopped.

### Bug Fixes
- **Self-service content types no longer ask for a page** — selecting a self-service content type in the request wizard now goes straight to the access request form. Previously the page list stayed visible and the form often only appeared after picking a page, which wasn't relevant to an access request.

### Improvements
- Various security and maintenance updates.

## 1.8.0


### Features
- **Video attachments** — change requests now accept video files (MP4, MOV, WebM and AVI) alongside the existing image and document types.
- **Larger attachments** — the per-file upload limit has been raised from 10MB to 128MB, so screen recordings and video walkthroughs fit comfortably.
- **Automatic attachment cleanup** — attachment files are now removed 30 days after a request is completed, declined or cancelled, keeping server storage under control. The request still shows what was attached and when it was removed, and reopening a request within the 30 days protects its files.

### Improvements
- All recurring jobs (daily reminders, upload cleanup) now run through a single scheduler, so future scheduled tasks won't need new hosting panel entries.
- Various security and maintenance updates.

## 1.7.0


### Features
- **Access requests** — content types managed outside the change process (like Events) now have a proper access request workflow. Requesters say who needs access (themselves or a colleague) and why, and the request goes through the normal approval flow.
- **Training before access** — once an access request is approved, the person needing access automatically receives an email with the training video and a confirmation link. They confirm they've watched it and feel competent, the team is notified to set up access, and the person gets a "your access is ready" email once it's done. Requests show new "Awaiting Training" and "Training Confirmed" statuses throughout, including on the public tracking page.
- **Training video per content type** — each self-service content type has its own training video link, set in Content Type settings.
- **Three new email templates** — Training Requested, Training Confirmed and Access Granted, all editable and previewable in the email template editor.

### Bug Fixes
- Requesting access to a self-service content type no longer fails with a "cpt slug" error when no page is selected.
- Access requests now display as access requests — not as page changes against a placeholder page — on the approval page, in emails, in the admin back end and on the tracking page.
- Requests that have been completed, declined or cancelled no longer appear under "other outstanding approvals" on approver pages, and their unused approval links are deactivated.

### ⚙️ Action required after updating
Set a **training video URL** on each self-service content type (Settings → Content Types → edit → Training video URL). Without it, approved access requests wait at "Approved" and the training email isn't sent (a note on the request explains why).

## 1.6.1


### Features
- **Reading-age awareness** — when a requested change makes the wording more complex (raising the reading age), the requester is asked whether the change is really needed, and approvers see it clearly flagged on the approval page — the current → new reading age (with the UK average of 9–10 for context) and an inline highlight of exactly what changed. Approving such a change now asks for confirmation.

### Also included since 1.5.1 (from 1.6.0)

### Features
- **Scheduled changes** — set the date a request is scheduled for. Scheduling stops the SLA timer, and the assigned admin gets a reminder email on the day it's due.
- **Clearer change requests** — requesters now supply the current text and an inline highlight shows exactly what's being added and removed.
- **Governance checkpoint** — a short confirmation after choosing a page steers requesters to the correct page (or to contact the team) rather than repurposing a random one.

### Bug Fixes
- Line items can no longer be marked done before a request has been approved.
- Approval notification emails show the person's name correctly instead of a placeholder.
- Fixed an error that could occur when automated chase reminders were sent.

### ⚙️ Action required after updating
The "scheduled for action today" reminder needs a daily scheduled task. In your hosting control panel, add a **Scheduled Task** that runs each morning:

```
php <your-site-path>/artisan requests:notify-scheduled-today
```

## 1.6.0


### Features
- **Scheduled changes** — you can now set the date a request is scheduled for. Scheduling stops the SLA timer (the agreed date becomes the commitment), and the assigned admin gets a reminder email on the day it's due.
- **Clearer change requests** — when requesting a change to existing content, the requester now supplies the current text and an inline highlight shows exactly what's being added and removed, so it's obvious at a glance what should change.
- **Governance checkpoint** — a short confirmation after choosing a page reminds requesters to select the correct page (and contact the team if theirs isn't listed) rather than repurposing a random page or asking for a new page in the change box.

### Bug Fixes
- Line items can no longer be marked done before a request has been approved.
- Approval notification emails now show the person's name correctly instead of a placeholder.
- Fixed an error that could occur when automated chase reminders were sent.

### ⚙️ Action required after updating
The new "scheduled for action today" reminder needs a daily scheduled task. In your hosting control panel, add a **Scheduled Task** that runs once each morning:

```
php <your-site-path>/artisan requests:notify-scheduled-today
```

Everything else works without it — only that daily reminder email won't be sent until the task is in place.

## 1.5.1

### Fixes

- Fixed a stray horizontal scrollbar on the **Email log** screen. The table now fits within the page width; long recipient addresses are shortened with an ellipsis and shown in full on hover.

### Maintenance

- Various security and maintenance updates.

### Carried over from 1.5.0

- **Reading age indicator now appears on all existing forms.** Previously it only showed on content fields created or re-saved since v1.4.0; it now shows automatically on every text and rich-text field, with the submission readability warning applying consistently. Fields where it was deliberately switched off stay off.
- Updated underlying dependencies to their latest supported versions.

## 1.5.0

### Fixes

- **Reading age indicator now appears on all existing forms.** Previously the indicator only showed on content fields created or re-saved since v1.4.0; forms set up before then displayed nothing even though the feature was meant to be on by default. It now shows automatically on every text and rich-text field, with the submission readability warning applying consistently. Fields where it was deliberately switched off stay off.

### Improvements

- Updated underlying dependencies to their latest supported versions.

## 1.4.0 and earlier

See the [GitHub releases page](https://github.com/cinsekrap/wp-change-manager/releases).
