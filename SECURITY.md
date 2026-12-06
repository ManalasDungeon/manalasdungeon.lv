# Security policy

This repository is the source of the live website **https://manalasdungeon.lv**. Only the current
`main` branch, which is what runs on the site, is supported.

## Reporting a vulnerability

Please report security issues **privately**, not as a public issue:

- **GitHub:** *Security* tab → *Report a vulnerability* (private vulnerability reporting), or
- **E-mail:** marko.nakari@inbox.lv — the same contact as in
  [`/.well-known/security.txt`](https://manalasdungeon.lv/.well-known/security.txt) (RFC 9116).

Reports in Latvian, English or Finnish are welcome. Helpful details:

- the affected page or URL and what an attacker could do
- steps to reproduce (requests, payloads, screenshots)
- your name or handle, if you would like to be credited

I will confirm receipt within a week, keep you updated while the issue is being fixed, and credit you
once the fix is live, if you wish. This is a personal site, so there is no bug bounty.

## Scope

In scope: the code in this repository and the pages it serves on manalasdungeon.lv, including
`/vitrupe/` and the passkey-protected admin.

Out of scope:

- the hosting provider's infrastructure (server software, cPanel, mail)
- denial-of-service, spam or brute-force volume testing
- social engineering and physical attacks
- reports from automated scanners without a demonstrated impact
- missing best-practice headers that have no practical exploit

## Testing rules

Please act in good faith: test only with your own data, do not access or change other people's data
(for example guestbook entries), and keep automated scanning light — the site runs on shared hosting.
The site is also scanned on every push with OWASP ZAP against a local copy (`tests/zap/`), so a local
copy is the best place for heavier testing: see [Running it locally](README.md#running-it-locally).
