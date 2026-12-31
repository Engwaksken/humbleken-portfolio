# API v1

All endpoints live under `/api/v1`, accept and return JSON (send `Accept: application/json`),
and are consumed by the Flutter app in [`mobile/`](../mobile). Image and media fields are
absolute URLs or `null`. Timestamps are ISO 8601 strings.

## Conventions

- **Single resources** are wrapped in `{"data": {...}}`.
- **Paginated collections** return `{"data": [...], "meta": {"current_page", "last_page", "per_page", "total"}}`
  and accept `?page=N`.
- **Validation errors** use HTTP 422 with Laravel's envelope:
  `{"message": "...", "errors": {"field": ["..."]}}`.
- **Other errors** return `{"message": "..."}` with 401 (missing/invalid token), 403 (forbidden,
  e.g. unverified email or closed ticket), 404, 429 (rate limited) or 503.
- **Authentication** uses Sanctum personal access tokens: `Authorization: Bearer <token>`.
  Customer tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 30 days), staff tokens after
  `SANCTUM_STAFF_TOKEN_EXPIRATION` minutes (default 7 days).
- Public content is only ever published/active content.

## Public content

| Method | Path | Description |
| --- | --- | --- |
| GET | `/health` | `{"status": "ok", "service": "..."}` |
| GET | `/site` | Brand, theme colours, contact details, social links, feature flags, maintenance state |
| GET | `/pages/home` | Every editable home-page section plus featured services/projects |
| GET | `/pages/{key}` | `key` is `services`, `approach`, `booking` or `contact` |
| GET | `/services` | All active services and active categories (not paginated) |
| GET | `/services/{slug}` | One active service |
| GET | `/feed` | Published articles and projects together, newest first, paginated (10). Filters: `type` (`article` or `project`), `q`, `items` (saved keys, such as `article-3,project-7`) |
| GET | `/projects` | Published projects, paginated (12 per page) |
| GET | `/projects/{slug}` | One published project |
| GET | `/articles` | Published articles, paginated (10). Filters: `q`, `category` (slug), `tag` (slug) |
| GET | `/articles/{slug}` | One published article |
| GET | `/article-categories` | Categories with at least one published article |

### `GET /site`

```json
{"data": {
  "brand_name": "IT Problem Solver",
  "tagline": "Engineering solutions and technical consulting",
  "logo_url": "https://example.test/site-assets/logo?v=1a2b3c4d",
  "logo_dark_url": null,                   // optional light-coloured logo for dark backgrounds
  "sticky_logo_url": null,                 // optional alternative logo for the scrolled/sticky header
  "favicon_url": null,
  "theme": {"primary": "#077784", "secondary": "#14263d"},
  "contact": {"email": "hello@example.test", "phone": null, "whatsapp": null, "business_hours": null, "address": null},
  "social_links": [{"platform": "linkedin", "url": "https://..."}],
  "currency": {"code": "UGX", "symbol": "UGX", "decimals": 0},
  "payments": {
    "iotec": false,                         // ioTec Pay mobile money is configured
    "bank": {"bank_name": "...", "account_name": "...", "account_number": "...", "branch": null, "swift": null},  // or null
    "mobile_money": {"provider": "MTN Mobile Money", "number": "...", "name": "..."},                         // or null
    "instructions": null
  },
  "features": {"projects": true, "articles": true, "chatbot": false},
  "maintenance": {"enabled": false, "message": null}
}}
```

### `GET /pages/home`

```json
{"data": {
  "hero": {
    "eyebrow": "...", "title": "...", "intro": "...",
    "primary_label": "Explore services", "secondary_label": "Book a consultation",
    "aside": "card",                       // "card" | "image" | "none"
    "image_url": null, "image_alt": "", "video_url": null,
    "card": {"eyebrow": "...", "text": "...", "steps": ["...", "..."], "link_label": "Send an enquiry"}
  },
  "guide": {"enabled": true, "heading": "What do you need help with?"},
  "services": {"enabled": true, "eyebrow": "What we do", "heading": "Services", "link_label": "All services", "items": [ServiceSummary]},
  "why": {"enabled": true, "eyebrow": "...", "heading": "...", "items": [{"icon": "fa-comments", "heading": "...", "text": "...", "image_url": null}]},
  "projects": {"enabled": true, "eyebrow": "Portfolio", "heading": "Recent work", "link_label": "All projects", "items": [ProjectSummary]},
  "cta": {"enabled": true, "title": "...", "text": "..."}
}}
```

`why.items[].icon` is one of the Font Awesome names in `App\Support\PageContent::ICONS`
(`fa-comments`, `fa-scale-balanced`, `fa-circle-check`, `fa-shield-halved`, `fa-bolt`,
`fa-gears`, `fa-server`, `fa-network-wired`, `fa-laptop-code`, `fa-cloud`, `fa-lock`,
`fa-headset`, `fa-chart-line`, `fa-lightbulb`, `fa-clock`, `fa-users`).
`services.items` / `projects.items` are empty when the section is disabled or has no content.

### `GET /pages/{key}`

```json
{"data": {
  "key": "approach",
  "eyebrow": "Approach", "title": "...", "intro": "...",
  "image_url": null, "image_alt": "", "video_url": null,
  "body": "Optional extra text, plain text with line breaks",
  "steps": [{"title": "Optional", "text": "...", "outcome": null, "icon": null, "image_url": null}],
  "gallery": [{"image_url": "https://...", "caption": "..."}]
}}
```

`approach` also returns `principles` (`{enabled, heading, items: [{icon, heading, text}]}`), `project_enabled`
and `cta` (`{title, text}`). `steps` holds the approach steps for `approach`, the "what happens next" list for `booking`,
and is empty for other pages.

### `GET /privacy-policy`

`{"data": {"content": "Markdown", "updated_at": "2026-11-14" | null, "url": "https://.../privacy"}}`

`content` is always clean Markdown, even when the policy was pasted into the admin panel as HTML.

### Services, projects, articles

- `ServiceSummary`: `{id, slug, name, summary, category: {id, name, slug} | null, image_url}`
- `GET /services` → `{"data": [ServiceSummary], "categories": [{id, name, slug, description}]}`
- Service detail adds `description, delivery_method, estimated_duration, indicative_price, video_embed_url`.
- `ProjectSummary`: `{id, slug, title, summary, technologies: [string], image_url, published_at}`
- Project detail adds `body_markdown, body_html, video_embed_url`.
- `ArticleSummary`: `{id, slug, title, excerpt, category: {name, slug} | null, tags: [{name, slug}], published_at, reading_minutes, image_url, image_alt}`
- Article detail adds `body_markdown, body_html`.
- `GET /feed` → `{"data": [{"type": "article", "key": "article-3", "item": ArticleSummary}, {"type": "project", "key": "project-7", "item": ProjectSummary}], "meta": {...}}`
- `GET /article-categories` → `{"data": [{name, slug}]}`

## Public submissions (rate limited: 5/min per IP)

| Method | Path | Body | Success |
| --- | --- | --- | --- |
| POST | `/enquiries` | `name, email, phone?, service_id?, message (10-5000 chars)` | 201 `{"message": "..."}` |
| POST | `/booking-requests` | `name, email, phone?, service_id?, preferred_at (future datetime), message?` | 201 `{"message": "..."}` |
| POST | `/chatbot/messages` | `messages: [{role: "user"|"assistant", content}]` (1-12) | 200 `{"reply": "..."}`; 404 when the chatbot is disabled |

When automatic replies are on (admin Settings, Auto replies), the client is also emailed a
confirmation, and the `message` says so. Service details include `indicative_price` (number),
`indicative_price_formatted` (e.g. "UGX 250,000") and `currency`. Both price fields are `null`
when no price is set or the admin has hidden the price for that service.

## Authentication (rate limited: 6/min per IP)

| Method | Path | Body | Success |
| --- | --- | --- | --- |
| POST | `/auth/register` | `name, email, password, password_confirmation, device_name` | 201 `{"token", "user": User}` and a verification email |
| POST | `/auth/login` | `email, password, device_name, code?` | 200 `{"token", "user": User}`; 422 on bad credentials. Staff: see below |
| POST | `/auth/two-factor-code` | `email, password` | 202 `{"message"}`, emails a staff member a sign-in code |
| POST | `/auth/forgot-password` | `email` | 202 `{"message"}` (always the same message) |
| GET | `/auth/user` | – (Bearer) | `{"data": User}` |
| PUT | `/auth/notification-preferences` | `notification_preferences: {event: {channel: bool}}` (Bearer); events `ticket_reply`, `booking_update` for customers and `enquiry`, `booking`, `ticket` for staff who handle requests; channels `mail`, `app` (phone push) | `{"data": User}` |
| POST | `/devices` | `token` (FCM registration token), `platform?` (Bearer) | 201; the phone receives push notifications |
| DELETE | `/devices` | `token` (Bearer) | 204; call before `/auth/logout` |
| POST | `/auth/email/verification-notification` | – (Bearer) | 202 `{"message"}` |
| POST | `/auth/logout` | – (Bearer) | 204, revokes the current token |
| DELETE | `/auth/account` | `password` (Bearer) | 204, permanently deletes the account, its tickets and attachments, and linked bookings and enquiries; 422 on a wrong password, 403 for staff |

`User`: `{id, name, email, email_verified: bool, role: "administrator"|"editor"|"support"|"customer", role_label, can_manage_requests: bool, can_manage_content: bool, notification_preferences: {event: {mail: bool, app: bool}}}`.
`notification_preferences` lists the events for the user's role and is `{}` for editors.

### Staff sign-in

Staff (administrators, editors and support) need a second step, as in the admin panel. A password
alone never returns a token:

1. `POST /auth/login` without `code` returns 200 `{"two_factor": {"methods": ["app", "email"]}}`.
   It returns 422 on `email` when the account has no two-factor method; set one up in the admin panel first.
2. Optional: `POST /auth/two-factor-code` emails a code (valid 10 minutes, at most 3 per 10 minutes).
   Only when `methods` includes `email`.
3. `POST /auth/login` again with `code`: from the authenticator app, a recovery code, or the email.
   Each code works once. After 5 wrong codes the account waits 15 minutes.

Tokens are revoked, and phones forgotten, when a user's role changes, and for staff also when
their password or authenticator app changes.

## Support tickets (Bearer token and verified email)

Unverified accounts receive 403 `{"message": "Your email address is not verified."}`.
Tickets belonging to other customers return 404.

| Method | Path | Body | Success |
| --- | --- | --- | --- |
| GET | `/tickets` | – | Paginated `TicketSummary` (15 per page), most recent activity first |
| POST | `/tickets` | `subject, body (10-10000), attachments[]?` | 201 `{"data": TicketDetail}` |
| GET | `/tickets/{id}` | – | `{"data": TicketDetail}` |
| POST | `/tickets/{id}/replies` | `body (2-10000), attachments[]?` | 201 `{"data": TicketDetail}`; 403 when closed |
| GET | `/tickets/{id}/replies/{reply}/attachments/{index}` | – | File download |

Attachments are optional `multipart/form-data` files (max 5, 10 MB each:
pdf, png, jpg, jpeg, gif, txt, csv, doc, docx, xls, xlsx, zip). JSON bodies work when there are
no attachments. Ticket writes are rate limited to 10/min per user.

- `TicketSummary`: `{id, subject, status: "open"|"answered"|"closed", status_label, is_closed, created_at, last_activity_at}`
- `TicketDetail`: `TicketSummary` plus `replies: [{id, body, from_staff, author_name, created_at, attachments: [{index, name, download_url}]}]`.
  Internal staff notes are never returned.

## Staff area (Bearer token from a two-factor sign-in)

The role is checked on every request; 403 when it does not allow the area. Lists are paginated
(20 per page) and accept `?status=`.

| Method | Path | Who | Description |
| --- | --- | --- | --- |
| GET | `/staff/overview` | All staff | Counts and upcoming appointments. `requests` or `content` is `null` when the role cannot use it |
| GET | `/staff/enquiries`, `/staff/enquiries/{id}` | Administrator, support | Newest first |
| PUT | `/staff/enquiries/{id}` | Administrator, support | `status`: `new`, `in_progress`, `closed` |
| GET | `/staff/bookings`, `/staff/bookings/{id}` | Administrator, support | Newest first |
| PUT | `/staff/bookings/{id}` | Administrator, support | `status`: `new`, `contacted`, `confirmed`, `completed`, `declined`; `customer_note?` (max 1000; left as it is when not sent). A changed status notifies a customer with an account |
| GET | `/staff/tickets`, `/staff/tickets/{id}` | Administrator, support | Every customer's tickets, with internal notes. Attachments are listed by name only |
| PUT | `/staff/tickets/{id}` | Administrator, support | `status`: `open`, `answered`, `closed` |
| POST | `/staff/tickets/{id}/replies` | Administrator, support | `body (2-10000), is_internal?`. 201; a normal reply notifies the customer |
| GET | `/staff/articles`, `/staff/projects`, and `/{id}` under each | Administrator, editor | Drafts included; `body_markdown` only for one item |
| PUT | `/staff/articles/{id}`, `/staff/projects/{id}` | Administrator, editor | `status`: `draft`, `published` |

Phone notifications carry `data.route`, the app screen to open: `/account/...` for customers and
`/staff/enquiries/{id}`, `/staff/bookings/{id}` or `/staff/tickets/{id}` for staff.
