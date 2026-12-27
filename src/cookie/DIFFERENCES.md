# Differences from upstream

- Pass `null` to inherit the cookie jar's domain or SameSite setting. An empty string omits the attribute, so a single cookie can be host-only even when the jar has a default domain.
