# Sign-up

People make their own account on your panel. You decide who may, and what you want to know about them.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The page Sign-up with requests that wait for an answer](art/page.webp)

## What you get

A link on the sign-in page opens a form in the same place and the same look, so a theme that restyles the sign-in page restyles this too.
Whoever fills it in confirms the e-mail address with a link. Only then is there an account.

**Who may join** is one of five:

- After you agree. People ask, you see their answers and say yes or no. Both get an e-mail. This is how it starts.
- With an invite. You make codes and links, each with a number of uses, a last day and a note if you like.
- Certain e-mail domains, such as the one of your school.
- Everybody with an e-mail address.
- Nobody. The link on the sign-in page is gone.

An invite always opens the door, whichever of these you choose (except "Nobody").

**What people fill in:** username, e-mail and password, and first and last name if you want them. Add up to ten questions of your own: a line of text,
a choice, or a box to agree with a link to your terms. The answers stand with the request and on the page of the user.

**After joining:** a welcome text above the servers, until the person closes it. If you switch it on, also a first server made from an egg of your choice,
with the memory, disk and CPU you set, one per person and a limit for all of them together. It is off to begin with.

**Languages:** English, Arabic, German, French, Spanish, Russian and Simplified Chinese. The form has the language of the panel's sign-in page and can be changed on the page. The
e-mails come in the language of the form.

## Every feature in pictures

### Start from the sign-in page

A link under the form leads to the sign-up form.

![The sign-in page with the link Create an account](art/link.webp)

### Fill in the form

The form stands in the same place and look as the sign-in form, with your own questions.

![The sign-up form filled in with a name and e-mail address](art/form.webp)

### Join with an invite

The link of an invite puts the code in by itself.

![The sign-up form with an invite code already entered](art/invite.webp)

### Answer requests

Each request shows the answers. Let the person in or refuse.

![Three people waiting, with their answers and two buttons each](art/requests.webp)

### Refuse with a reason

![The card that asks before refusing, with a box for a reason](art/yes-no.webp)

### Let in somebody who did not confirm

Under "Not confirmed" you can let a person in yourself.

![The list filtered to people who did not confirm their address](art/unconfirmed.webp)

### See the invites

Each one shows how often it was used and until when it works.

![The list of invites with codes and uses](art/invites.webp)

### Make an invite

![The card for a new invite](art/new-invite.webp)

### Say who may join

Five choices, from nobody to everybody.

![The settings with the five choices of who may join](art/settings.webp)

### Ask your own questions

A line of text, a choice or a box to agree.

![Three questions being edited: a choice, a text and a box to agree](art/questions.webp)

### Choose what happens after joining

A welcome text, and a first server if you switch it on.

![The welcome text and the switch for a first server](art/after.webp)

### Set the protection

![Limits, blocked e-mail domains and the check against robots](art/safety.webp)

### Greet the new person

The welcome text stands above the servers until it is closed.

![The list of servers with the welcome text on top](art/welcome.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page Sign-up in Arabic, laid out right to left"> <img src="art/phone.webp" width="26%" alt="The sign-up form on a phone">

## Install

    byp install https://github.com/byteprinthq/signup

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions.

The panel has to send e-mail, and its queue worker and cron job have to run, as for the panel itself. Without e-mail nobody can confirm an address. You can
then let people in yourself, under "Not confirmed".

## Settings

Everything stands on Admin, Sign-up, in the tab "Settings". The link to give to people is on the same page, and `your-panel/signup` works too.

- Sign-ups per connection and day: 5 to begin with. Raise it for a school, where many share one connection.
- The link works for 48 hours. Requests nobody confirmed are deleted after 3 days. There was no account yet.
- Blocked e-mail domains: a list of known throw-away addresses that you can change.
- Check against robots: Cloudflare Turnstile or hCaptcha, only if you enter their keys.

## Through Zrzur

With Zrzur Bot, administrators can get "people wait to be accepted" through Zrzur instead of or besides the e-mail, and a room can be told of each new person who waits. The person who signs up is written to by e-mail only: there is no account to connect yet. Accepting is done in the panel.

## Rights

Only administrators see the page, the requests and the answers. The form can never set anything but the fields you see: nobody becomes an administrator
with it. Requests, answers, invites and changed settings stand in the activity log.

## How it is kept safe

- The same answer for a known and an unknown e-mail address. The owner of a known address gets a letter that says there is an account already.
- A link opened in another browser asks for the password chosen in the form. So nobody can sign up with your address and wait for you to click.
- The password is only kept as a hash. The link is signed and ends.
- Limits per connection, per address and for guessed invite codes, a field only robots fill in, and a shortest time to fill in the form.
- The keys of the robot check are encrypted.

## Good to know

- The form says when a username is taken. It has to, so usernames can be found out by trying, within the limits.
- The panel needs a first and last name for every account. If you do not ask for them, the username and a "-" stand there.
- The first server is made with the first Docker image and the standard values of the egg. An egg that needs a value without a standard cannot be used, and the page
  tells you so.
- If there is no room for a first server, the person still gets the account. The request says what was missing.
- What happens after a request, the letter included, runs in the panel's queue, like all its e-mails. Without a running queue worker nobody gets a link.
- A form is good for one request and for six hours. The page fetches a new one by itself.
- Behind a proxy the panel has to know it (`TRUSTED_PROXIES`), or everybody counts as one connection.

## What leaves your panel

Nothing but the e-mails, sent the way your panel sends them. If you switch on the check against robots, the browser of whoever opens the form loads it from
`challenges.cloudflare.com` or `hcaptcha.com`, and your panel asks the same service whether the check was passed. It gets no names or addresses from your panel.
Mention it in your privacy text.

## Remove it

    byp remove signup

The requests, answers and invites are deleted with it. The accounts and servers stay. Do not disable the extension first: a disabled one
cannot clean up after itself, and its two tables (`signup_people`, `signup_invites`) stay behind. If that happened, install it again and remove it while it is on.

## Build it yourself

    byp dev

Tests for a panel you can break: `tests/rules.php` asks every address as nobody, as a user and as an administrator, `tests/server.php` makes a real first server,
`tests/timing.php` measures whether the time of an answer tells that an address is known.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
