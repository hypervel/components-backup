# Differences from upstream

- Subclasses of `MailServiceProvider` should override `registerHypervelMailer()` in place of Laravel's `registerIlluminateMailer()`.
- Hypervel uses `mail.default` and named `mail.mailers` entries. Laravel 6-style `mail.driver` and top-level transport configuration are not supported.
- Hypervel omits Laravel's legacy `Attachment::fromCloudStorage()` helper. Use `Attachment::fromStorageDisk(...)` with a named disk instead.
- Hypervel supports Amazon SES through SES v2 only. The `ses` mailer uses the `ses-v2` transport.
- The Postmark and Cloudflare transports read their credential only from `key`. Laravel's legacy `token` name is not supported in mailer or `services` configuration.
- Dynamic `with` methods on a mailable, such as `withOrder()`, are not supported and throw a `BadMethodCallException`. Call `with('order', $value)` instead, so a misspelled method name is an unknown method rather than a new view parameter.
