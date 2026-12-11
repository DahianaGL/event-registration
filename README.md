# Event Registration for WordPress (portfolio demo)

A WordPress plugin that turns one page into an event landing page with registration. Built as a demo for a **fictional** studio (Northlight Studio, a free product photography workshop). All data is invented.

![Event page](screenshots/1-form-desktop.png)

## Features

- Registration confirmed by email, with a live seat limit
- Designed confirmation email and add-to-calendar file
- Countdown, program, gallery, map and FAQ, all configured from the shortcode
- Attendee list in the dashboard and CSV export
- Responsive, respects reduced-motion settings, no front-end libraries
- Title, meta description, Open Graph and schema.org `Event` data (skipped when Yoast or Rank Math is active)

## Security

| Risk | Measure |
|---|---|
| Filling seats with fake sign-ups | A seat is taken only after confirming the emailed link; pending requests expire in 24 h |
| Using the form to email third parties | 5 requests per hour per visitor, 60 emails per hour per site, 10 minute resend pause; the first email carries no visitor-typed text |
| Requests sent outside the event page | Handled only on a published, unprotected page that contains the shortcode |
| Forged or replayed links | Random single-use token, stored hashed |
| CSRF and bots | WordPress nonce and honeypot field |
| Finding out who registered | Same answer for new and registered addresses |
| Injection | Input validated, output escaped, CSV cells neutralized against spreadsheet formulas |
| Overselling | Database lock around seat changes |

Limits: no CAPTCHA, so a distributed attack could use up the hourly email quota; behind a proxy or CDN the per-visitor limit sees the proxy address; full-page caching must exclude the event page.

## Install

1. Copy this folder to `wp-content/plugins/event-registration/` and activate it.
2. So the emails are delivered, set the sender and app password under **Registrations → Email** (or define `SER_SMTP_USER`, `SER_SMTP_PASS` and `SER_SMTP_HOST` in `wp-config.php`), or use any SMTP plugin.
3. Add the shortcode to a page:

```
[event_registration brand="My Studio" title="Product photos" accent="that sell." start="2027-01-23 10:00" end="2027-01-23 13:00" location="Medellín" capacity="20"]
```

Optional attributes: `intro`, `contact`, `hero`, `photo`, `map`, `canvas="yes"` (page without the theme header and footer), `whatsapp="yes"` (placeholder button), `notice` (banner and email footer, e.g. to label a demo), `seo_title`, `description`, and the lists `highlights`, `agenda`, `faq`, `gallery` written as `a|b;c|d`.

The map is a Google Maps embed, so visitors connect to Google: mention it in the site privacy policy.

## Credits

Photos from Pixabay, see [assets/CREDITS.md](assets/CREDITS.md). Tests: [TESTING.md](TESTING.md).
