# Testing

Environment: local WordPress 7.2, PHP 8.2, MySQL 8.0, default block theme, sample data (`example.com`). Outgoing mail was captured to a log, not sent.

## Automated

`php tests/unit.php`: input rules, CSV escaping and the rate limit (no WordPress needed).

## End to end (run against the local site)

All of these passed on the 1.4.0 code: security headers; invalid email, link in the name, HTML injection, bad nonce and honeypot; requests sent outside the event page store nothing and send nothing; a pending request takes no seat and is not re-sent within 10 minutes; opening the emailed link does not confirm by itself; forged, reused and expired links are rejected; same answer for an already registered address; 5 requests per hour per address; seat 21 is refused; sold-out state; page title, description, canonical, social tags and Event structured data; calendar file; unpublished page does not respond; attendee list with status; CSV only for administrators and only with confirmed seats.

## Visual

Desktop and mobile layouts checked at 1600, 1280, 1100, 800 and 390 px without horizontal overflow.

## Not tested

Real mail delivery, a physical phone, other themes, page caching, Lighthouse scores, and two people confirming the last seat at the same instant (it is guarded by a database lock).
