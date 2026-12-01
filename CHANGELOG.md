# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-01

### Added
- Reminder sequence of up to 3 emails per store view: delay, subject, message, template and discount code per email.
  Delays count from the last change to the cart, with at least the gap between delays between two emails.
- Detection by cron every 15 minutes: active carts with items and an email address. Stops on order (any area),
  order by the same email with another cart, unsubscribe, or after "Stop After (Days)". One cart per address per run.
- One-click cart restore for guests; registered customers sign in. Prices are refreshed and the discount applied.
- One-time discount codes generated from a chosen cart price rule (Specific Coupon + Use Auto Generation).
- Unsubscribe page with a confirm button (safe from mail link scanners); optional newsletter-subscribers-only mode.
- Optional guest email capture on the Luma checkout (also used by Hyvä Theme stores), with a notice.
- Report under Marketing > Communications > Abandoned Cart Emails: carts reminded, emails sent, click-back rate,
  orders recovered and recovered revenue (30 days / all time), latest reminders, "Send Due Reminders Now".
- CLI: `meetmage:abandoned-cart:run [--dry-run]` and `meetmage:abandoned-cart:test --quote --email --step`.
- Email template "MeetMage Abandoned Cart" with cart items, discount box, restore button and unsubscribe link.
