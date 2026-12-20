# Continue with Google

Phase 2, step 12. People can sign up and log in with their Google account on app.m3een.io and on any academy's
site. This includes academy sub-domains and custom domains. The button is hidden on admin.m3een.io: Super Admin staff
keep password plus two-factor authentication.

## Setting it up (once, for all of M3een)

1. In Google Cloud Console, create an **OAuth client** of type **Web application** under **APIs & Services →
   Credentials**. First set up the consent screen with the app name M3een and the scopes `openid`, `email` and
   `profile`.
2. Add one **Authorised redirect URI**: `https://app.m3een.io/auth/google/callback`. For staging, use the staging
   central host. Academy domains do not need to be listed, because Google only ever talks to app.m3een.io.
3. Put the client id and secret in the server's `.env` as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`, then
   recreate the app containers. While these are empty, the button is hidden and the routes return 404.

The steps are the usual Google OAuth setup. Not yet checked against a real Google client; try it on staging first.

## How it works

- On app.m3een.io: `/auth/google` → Google → `/auth/google/callback` → signed in.
- On an academy host:
    1. `/auth/google/start` keeps a random flow secret in this host's session. It sends a note to app.m3een.io, signed
       with the app key, naming the academy, the host and a hash of the secret. It expires after 10 minutes.
    2. app.m3een.io → Google → callback. The callback stores a one-time code for two minutes and sends the person back
       to the same host at `/auth/google/complete`.
    3. That page checks the code, the academy and the flow secret, then signs the person in. A code works once, and
       only in the browser that started the flow. This stops someone from signing another person into their own
       account through a link.
- Google is used through OpenID Connect: authorization code with PKCE (S256), `state` and `prompt=select_account`.
  The endpoints are from Google's discovery document. The profile comes from the userinfo endpoint over the
  server-to-server connection.

## Which account

1. If an account is already linked to this Google account (`users.google_sub`), that account is used.
2. Otherwise, if an account has the same e-mail, it gets linked. Google must say the e-mail is verified.
    - If that account's e-mail was never verified, someone else may have opened it with this address. Its password
      is replaced, its sessions end, and the e-mail is marked verified.
    - If it is already linked to a different Google account, sign-in is refused.
3. Otherwise a new account is made, with its e-mail already verified.
    - Coming from an academy, the new account becomes a student there, as with the sign-up form.
    - Academies that ask for a school grade show the usual "join this academy" page instead.

People with two-factor authentication still get the code challenge after Google. Error messages come from a fixed
list (`google_error` is a key, not text), so a crafted link cannot put its own words on the login page.

## Tests

`tests/Feature/Auth/GoogleSignInTest.php` uses simulated Google replies and covers:

- sign-up on app.m3een.io;
- the academy round trip, including one-time use and the same-browser check;
- a new student joining the academy;
- a forged return note;
- an unverified Google e-mail;
- taking over an unverified local account;
- two-factor authentication;
- when the button is shown.
