# Changelog

All notable changes to this project are in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

This file lists the changes to the code for each release. The release notes for users are in `getting-started/release-notes.md` of the [docs repository](https://github.com/amedina068/feedbackpilgrim-docs).

## [Unreleased]

## [0.2.0] - 2026-12-31

**This version has security corrections. Update as soon as possible.** Version 0.1.0 and earlier have the faults.

Before you update, make a backup. The update changes the database, and only the backup can undo these changes.

After you update:

1. End the old sessions with the command for your install. All users and customers must sign in again.
   - Docker: `docker exec feedbackpilgrim php artisan tinker --execute="DB::table('sessions')->delete();"`
   - Docker Compose: `docker compose exec web php artisan tinker --execute="DB::table('sessions')->delete();"`
   - No Docker: `php artisan tinker --execute="DB::table('sessions')->delete();"`

   These commands are for `SESSION_DRIVER=database`, the value of the Docker image. If you use another driver, set a new name in `SESSION_COOKIE` and restart the app.
2. If you removed a user in the past, make a new identity secret for each project of that user. Then put the new secret in your app.
3. Look at the API tokens, the webhooks and the Slack connection of each project. Delete the ones that you do not know.
4. If you use an NGINX file from `deploy/nginx`, copy the new version.

The status menu of a post works again. A status change sends an email to the author and to the voters of the post.

### Security

- Users: a user of a project can act only as themselves or as a customer on the public site, not as another user. For your customers, `init` does not change.
- Users: the sign-in links and the sessions of a user end when the owner deactivates, deletes or removes this user.
- **View site as contact** is now a form with a CSRF token.
- Public site: a page, or an email about a comment, never shows the email of a contact as a name. A contact with no name shows as "Anonymous". The search of the public testimonials page does not read the username. A migration removes the emails from the usernames of the testimonials that have a contact.
- Login: each account has a limit of 20 failed tries per hour, from all addresses together. A known device has its own count, so another person cannot lock the owner out. The login accepts the email only as it is stored, in any letter case.
- Password: a new password ends the other sessions of the user. A password reset, and `fp:user:password`, also revoke all the API tokens of the user. After a reset, create a new token for each integration. A password change on the **Profile** page keeps the tokens.
- `fp:user:password` also shows a one-time login link.
- Email: a new email address on the **Profile** page needs the current password. The old address gets an email about the change.
- Logs and sessions: the access log of NGINX hides the query of each URL and the tokens in the links. The session does not keep the token of a form that has an error.
- The Composer and npm packages with published security advisories are updated. If you run Feedback Pilgrim from the source, run `composer install` after the update.

### Added

- The installer offers to install Docker when Docker is missing on Linux. `--install-docker` installs it with no question. When your user cannot use the Docker socket, the installer uses `sudo` for the docker commands.
- Extension points for a hosted edition or a plugin: `App\Contracts\Entitlements` can limit dashboard access and new projects, and `DashboardNavigation` and `DashboardBanners` add dashboard links, with an optional icon, and notices. With no extension, nothing changes.
- A daily task that deletes the failed queue jobs that are older than 30 days. It runs at 07:00 UTC. The first run deletes all the old failed jobs, so retry the jobs that you need before you update.

### Fixed

- In each list of the public API, `next_page_url` and the other page links keep `per_page`, the filters and the order. Before, the links had only the page number, so an export that followed them lost records. When more records have the same sort value, each record is on one page only.
- `fp:status` shows the version of the Docker image, for example `0.2.0`. Before, it showed `1.0.0+no-version-set`. An image that you build from a clone shows `dev`.
- The only owner of an instance cannot delete the account while other users exist. Before, the instance stayed without an owner, and nobody could open the admin area.
- The installer shows the error of Docker when the image download fails. When your user could not use the Docker socket, the installer said that the daemon did not answer.
- The kanban board at `/board` shows its columns and posts. Before, the page was empty below **Manage statuses**.
- When you move a post on the kanban board, the board keeps only its own posts. Before, the server also sent the posts of the other boards.
- The kanban board saves the order of the posts in a column. Before, a post that you dropped between other posts went to the end of the column.
- The kanban board hides archived posts, as the post list does.
- The kanban board says who gets an email when a post moves to another status. The emails do not change.
- A **Log out** button in the dashboard sidebar and in the mobile menu. Before, the dashboard had no way to end the session.
- On a phone, the tags of the post form no longer cover each other. Before, a tap on the end of a tag name could check the next tag.
- On a phone, a long word or a long URL wraps in the post list and on the post page, in the dashboard and on the public site. Before, the page became wider than the screen.
- A new post without a board goes to the first public board. Before, a contact post from the public site or the widget went to a private board when that board came first. If no board is public, the post goes to the first board, and the contact goes back to the post list.
- The menu on the page of a post changes the status and archives the post, with a mouse and with the keyboard. Before, the menu closed and nothing happened.
- **Show completed** in the menu of the public posts page works, and it changes to **Hide completed**. Before, the menu closed and the list did not change.
- The status badge on the public posts list, the home page and the post page shows the name of the stage of the post. Before, a post in the "Planned" stage showed "In Progress", and a post in the "Complete" stage showed "Shipped". A post in an open or a closed stage shows no badge, as before.
- The form fields of the dashboard have a dark background. Before, some fields showed light text on a white background, for example the filters, the board names and the notes.
- The content of posts, release notes and notes in the dashboard has light text. Before, the text was dark gray on a dark background.
- The dashboard, the public site, the login, the setup, the documentation and the widget pass the automatic accessibility checks of axe for WCAG 2.2 AA. The changes include the contrast of small text and of buttons, the order of the headings, the names of form fields, and keyboard access to long code blocks.
- The API reference, the testimonials and the instance users no longer scroll to the side on a phone.
- A testimonial without a title has a heading with the name of its author.

## [0.1.0] - 2026-11-25

The first public release.

### Added

- `install.sh`, an installer for a server with Docker. It asks only for the domain and ends with the setup URL.
- `INSTALL.md`, the install steps for an AI agent.
- The MCP tool `list_posts` accepts `board_id`, like `GET /api/public/v1/posts`.
- A **Token name** field on the API Tokens settings page. The token list shows the name, so the user can tell the tokens apart.
- The OpenAPI spec in `docs/api/openapi.yaml`, with the widget `init` call and the key that each operation needs. A Postman collection and environment are in `docs/api/`.
- Each webhook request has `X-FeedbackPilgrim-Timestamp` and `X-FeedbackPilgrim-Signature-V2`, an HMAC-SHA256 of `timestamp.body`. Receivers can reject an old or replayed request.
- Each webhook request has an `X-FeedbackPilgrim-Delivery` ID. Each retry sends the same ID.
- An edit page for a release note in the dashboard. Before, the **Edit** link returned 404.
- A **Settings > Project** page to change the name, the website and the logo of a project.
- A **New project** item in the project selector. It opens the form for a new project.
- Rename and delete a tag on its page in the dashboard. A delete removes the tag from posts, contacts and release notes.
- The `LICENSE` file. Feedback Pilgrim is under the GNU Affero General Public License version 3 (AGPL-3.0).
- An **Import** button on the Testimonials page. It imports a CSV export from Senja. Each row with text becomes an approved testimonial. A second import of the same file skips the rows that are already imported, and the result shows their count. A queued job copies each avatar to the app storage, so the public site does not load images from Senja.
- Example files in `deploy/` for an install without Docker: NGINX, Caddy, systemd and Supervisor. An NGINX example for a proxy in front of the Docker stack.
- A **Settings > Email** page to send email from the domain of a project through Amazon SES. The page shows the DNS records, and the app checks a pending domain every 10 minutes. Until SES verifies the domain, emails go out from `MAIL_FROM_ADDRESS`. The new `AWS_SES_*` values are optional.
- Feedback boards with posts, votes, comments, tags and stages. A project can have more than one board.
- A public site for each project on its own subdomain, with the posts, the roadmap, the release notes and the testimonials.
- Revenue weighting: the MRR and the LTV of each contact, and a sort of the requests by revenue.
- Release notes, and a notification to the voters when a request ships.
- Testimonials with a rating, and an approval step before a testimonial shows.
- An embeddable widget (`pilgrim.js`) that signs in the users of your app with a publishable key and an HMAC `userHash`.
- A versioned REST API with an OpenAPI document and a Postman collection.
- An MCP server for AI agents, with tools for posts, comments, release notes, contacts, testimonials and tags.
- Signed webhooks and Slack messages.
- A weekly report (`fp:weekly`) that the scheduler starts each Monday.
- Self-hosting with Docker Compose: web, queue worker, scheduler, MySQL and Redis.
- A Docker image on GHCR for each release, for `linux/amd64` and `linux/arm64`, and `docker-compose.image.yml` to run it without a build.
- A first-run setup page and the `fp:install` command to create the owner of the instance.
- Open and closed registration modes, an owner role, user deactivation and account recovery commands (`fp:user:list`, `fp:user:password`).
- Optional Mailgun, Amazon SES, Rollbar and Plausible.

### Changed

- `/setup` without the correct token shows the commands that print the setup URL, instead of an empty token field. After setup, `/setup` sends the visitor to the login page instead of a 404.
- The README starts with a one-command quickstart. The long self-hosting text moved to the docs repository.
- The license in `composer.json` and `package.json` is `AGPL-3.0-only`. Before, `composer.json` had the `MIT` value of the Laravel skeleton.
- The default image in `docker-compose.image.yml` is `ghcr.io/amedina068/feedbackpilgrim`.
- The SMTP mailer reads `MAIL_SCHEME` (`smtp` or `smtps`). `MAIL_ENCRYPTION` had no effect in Laravel 13, so `.env.example` and `config/mail.php` no longer use it.
- The seeders make `test@example.com` the owner, and they create the project `demo` at `http://demo.localhost:8000`.
- The Compose files publish the port of the `web` service on `127.0.0.1` by default. Set `APP_BIND=0.0.0.0` to accept traffic from other hosts.
- The Postman link on the API Tokens settings page downloads the collection that the spec makes (`/documentation/postman/download`). The old hand-made collection in `public/` is removed.
- `published_at` is the only publication switch of a release note. **Publish** sets the date if it is empty, and **Unpublish** clears it. The create form has no status field. Leave the date empty to save a draft. A migration copies the old status into `published_at` and removes the `status` column.
- The release note operations of the REST API and the MCP server accept `published` (boolean). The responses have no `status` field.
- A status change from the REST API or the MCP server now sends the same emails, webhooks and Slack message as a stage change in the dashboard.
- The REST API answers in JSON when a request has no `Accept: application/json` header. Before, an error came back as a redirect to `/login` or as an HTML page.
- Each error of the REST API and the widget `init` call has a `message` field. The `error` field stays for older clients.
- A missing record gives a message that names the record and the ID, for example `No post with ID 42 exists for the client of this token.` This applies to the REST API and the MCP tools.

### Deprecated

- The `X-FeedbackPilgrim-Signature` webhook header signs the body only. The next release removes it. Verify `X-FeedbackPilgrim-Signature-V2` instead.

### Removed

- The `alpinejs` package. The app did not start Alpine, so its directives did nothing. Vue components replace them.
- The `mitt` package. No code imported it.
- The message pages: `MessageController`, `MessageNoteController`, `MessageStatusController`, their views, and the `latest-messages` and `message-panel` components. No route or view used them. The `Message` model and its table stay.
- The lookup of the `custom_domain` client setting. Nothing in the app set it, and custom domains are not supported. A host outside `APP_DOMAIN` gets 404.

### Fixed

- The dashboard and the weekly report returned 500 on SQLite. The queries that rank the most active contacts used `HAVING` without `GROUP BY`. They now work on SQLite and on MySQL, with the same result.
- The **Delete Account** button on the profile page opened nothing. It now opens the dialog that asks for the password.
- The "Saved." message on the profile page stayed on the page. It now goes away after two seconds.
- A comment on a testimonial returned 500 and was not saved. The public site now saves the comment and shows it on the testimonial page.
- The API reference showed the wrong pagination fields. It now shows the Laravel paginator that the API returns.
- `GET /api/public/v1/testimonials?approved=false` returned the approved testimonials. It now returns the pending testimonials.
- The testimonial list of the REST API and the MCP server had no order without `sort_by`. It now lists the newest testimonials first.
- The widget `init` call returned 500 when `releaseNotes` had no `show` key. `show` is now optional.
- The **Settings > Embed Widget** page did not say that the links in the app need a `data-pilgrim-*` attribute, so a widget set up from this page showed nothing. The page now shows the link step, the `mrr` and `ltv` fields and the widget options.
- The contact **Edit** page returned 500. It now opens, keeps the tags of the contact checked, and shows an error under a field that is not valid. Before, a save removed all the tags of the contact.
- The dashboard and the public site did not show most success messages, for example "Vote added" or "Comment created". The layouts now show them.
- On the public site, a visitor who is not signed in and clicks the vote button, **New post** or **New testimonial** stays on the site and gets a message. Before, the visitor went to the admin login page. The vote count and the comment area tell the visitor how to sign in.
- The sort menu of the public posts page and the status menu of a post showed light text on a white panel. The menus now use the dark surface. The backdrops of the mobile filters and the widget modals have their transparency again.
- On the public site, the new post form and the comment form did not show an error for empty content or for too many files. The forms now show the error, and the new post form keeps the selected tags.
- Dashboard forms lost the input or hid the error after a validation error: the release note body, the post comment, the project subdomain and the testimonial settings. The forms now keep the input and show the error. The onboarding and register pages no longer have the title "Sign in to your account".
- When the server refused a drag on the roadmap board, the post stayed in the new column until the next reload. The board now puts the post back and shows the reason.
- The copy buttons said "Copied" when the browser did not copy the text, for example on a page served over plain http. They now say "Copy failed. Select the text." The new API token shows in full, so the user can select it.
- The release notes list in the dashboard ignored the sort and the tag filter, showed no vote count and no excerpt, and did not say which notes are drafts. It now does all of these. Four links to pages that do not exist (release note notes, all comments and all votes of a contact) are removed.
- The default testimonial request email started with the raw text `Hi {{ $contact->name ?? $contact->email }},`. The email body now accepts a `{name}` placeholder, and the old default greeting shows the name of the customer.
- A search or a sort on the dashboard posts page dropped the selected board. The focus ring of inputs and buttons was almost invisible (20% opacity). The Approve buttons of the testimonial list were inside the row link.
- The public site did not show the status on a post page, cut release note comments to two lines, and showed a blank page for a roadmap or a home page with no items. The author of a testimonial now sees that it waits for review. The release notes widget shows a loading, empty and error state.
- The widget never opened the newest release note by itself. The init call checked the note two times, and the second check always said "seen". The widget now opens a new note one time for each contact.
- **Unarchive** in the dashboard changed the first post of the project, not the post on the page. It now changes the post on the page.
- The **Publish** and **Unpublish** buttons of a release note returned 500. They now publish and unpublish the note, with a correct message.
- A tag delete from the REST API or the MCP server kept the links from the tag to release notes. It now removes them, as the spec says.
- The weekly report of Monday 09:00 covered the week that started on the same day, so it held only nine hours. It now covers the previous week, Monday to Sunday.
- `GET /posts?sort_by=<unknown value>` on the public site returned 500, and the value went into the SQL `ORDER BY`. The page now accepts only its four sorts. Another value shows the newest posts.
- The project form refused an empty website, because the `domain` rule referred to itself. An empty website now removes the "Back to" link of the public site.
- After an `APP_KEY` change, the widget settings page, the **Regenerate secret** button and each widget `init` call with a `userHash` returned 500. The page now says that the app cannot read the secret, the button makes a new secret, and the widget refuses the hash with 403.
- On the contact edit page, a click on **Remove field** for one custom field also hid the next field, and a save lost its value. Each row now has a stable ID, so only the selected row goes away. A new row also gets a field name that no other row uses.

### Security

- The app trusts the `X-Forwarded-*` headers only from the Cloudflare ranges or from the proxies in the new `TRUSTED_PROXIES` setting. Before this change, a client was able to set its own IP for the rate limits and the logs. If your proxy is not Cloudflare, set `TRUSTED_PROXIES`.
- The widget no longer accepts an old public Sanctum token as its key. A migration drops the `clients.legacy_widget_key_hash` column. The widget accepts only the publishable `pk_` key.
- The contact responses of the REST API and the MCP tools no longer include the `remember_token` of the contact.
- The dashboard and the public site send `X-Frame-Options: SAMEORIGIN` and `Content-Security-Policy: frame-ancestors 'self'`. A page of another site cannot frame them. The widget pages in `/iframe/*` still allow any parent. The pages also send `X-Content-Type-Options: nosniff` and `Referrer-Policy: strict-origin-when-cross-origin`.
- Widget `init` checks the contact fields: `email` is an email, `name` has at most 255 characters, `avatar` is an http or https URL, and `mrr` and `ltv` are numbers from 0. The custom fields have the metadata limits of the REST API. A request that breaks a limit gets 422.
- Without a `user_hash`, one IP address can create 20 contacts for each client each hour through widget `init`. After that, the call gets 429. Calls for existing contacts and calls with a valid `user_hash` do not count.
- The register, forgot-password, reset-password, confirm-password and password-change forms allow 10 requests each minute for each IP address. After that, they return 429.
- The public site and the widget limit the size of the text that a contact sends: post title 255 characters, post body 10000, comment 5000, testimonial 5000. A longer text gets a validation error.
- A contact can no longer vote or comment on a testimonial that is not approved, except an own testimonial.
- Emails show the post titles, comments and contact names that contacts write as plain text. Markdown links and HTML in this text no longer become links. This also applies to the testimonial request email: a Markdown link in its body now shows as text.
- Slack messages escape `&`, `<` and `>` in post titles and status names. A post title can no longer add a link or a mention such as `<!channel>`.
- An admin who is a member of more than one project now always acts as the admin contact of the current project. Before, the public site, a dashboard comment and a dashboard post without a contact were able to use the admin contact of another project.
- The post notes and contact notes pages change the post or the contact of the URL. Before, the post notes page changed the first post of the project, and the contact notes page returned 404.
- The posts and contacts pages of the dashboard accept only their listed sorts. An unknown `sort_by` value shows the default order. Before, it returned 500.

[Unreleased]: https://github.com/amedina068/feedbackpilgrim/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/amedina068/feedbackpilgrim/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/amedina068/feedbackpilgrim/releases/tag/v0.1.0
