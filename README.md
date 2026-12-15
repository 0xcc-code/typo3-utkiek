# Utkiek - Website check for cookies, trackers and external fonts

Shows which cookies, trackers and external fonts your website loads and
tells you when that changes. This extension connects a TYPO3 website to the
service Utkiek.

Utkiek looks at your website from the outside, the way a visitor's browser
does. It reports which cookies are set, which trackers and external services
are contacted, whether fonts are loaded from other servers, and whether legal
notice and privacy policy can be found. When something changes, for example
after an update, you get a message.

**This extension needs an account at
[utkiek.eu](https://utkiek.eu/typo3-website-check?utm_source=typo3-extension&utm_medium=plugin&utm_campaign=directory).** The scan itself runs on
the servers of Utkiek, not in your TYPO3. The extension contains the
connection only. The first scan, a 14-day trial and the Free plan cost
nothing. Continuous monitoring needs a paid plan, see
[plans and prices](https://utkiek.eu/plans).

## What the extension does

- **Proof of authorization without manual work.** Utkiek only scans websites
  whose owner agreed. The extension places the required meta tag on the start
  page of the website and answers the verification file below
  `/.well-known/`. No TypoScript and no change to the site configuration is
  needed.
- **Result in the backend.** The module "Utkiek" (Site Management) shows the
  traffic light, what changed since the previous scan, every open finding of
  the last scan and the third-party services Utkiek detected. Each finding
  links to its details in the Utkiek portal.
- **Dashboard widget**, if the system extension Dashboard is installed.
- **Scan now.** Start a scan after you changed something.
- **Scan after changes.** The extension notices when TYPO3 or an extension
  has been installed, removed or updated and asks Utkiek for a scan, because
  that is when new cookies and trackers arrive. Whether the scan starts
  depends on your plan. You can switch this off.
- **Badge without a third-party request.** If your plan includes the badge,
  the content element "Utkiek Badge" or the TypoScript object
  `lib.utkiekBadge` shows it where you place it. The image is stored on your
  website, so the browser of your visitors does not contact Utkiek.
- **Several websites in one installation.** Each website of the installation
  (site configuration) is connected on its own with its own key.

## What it does not do

- It does not block scripts or add a cookie banner. Apart from the meta tag
  for the proof, it only shows something on your website where you place the
  badge yourself.
- It does not load anything from Utkiek in the browser of your visitors or of
  your editors and sets no cookies.
- It does not give legal advice. Utkiek reports what it technically finds on
  your website.

The portal of Utkiek and the titles of the findings are in German. The
extension itself is in English and German.

## Requirements

TYPO3 13.4 or 14.3, PHP 8.2 or newer.

## Installation

With Composer:

    composer require utkiek/utkiek
    vendor/bin/typo3 extension:setup

Without Composer: install "utkiek" in the Extension Manager.

Then:

1. Open the module "Utkiek" below "Site Management" and select "Create
   account". Register with your website and confirm your email address.
2. In the Utkiek portal, open your domain, go to "Einstellungen" and select
   "Website-Schlüssel erzeugen". Copy the key.
3. Paste the key in the module and select "Connect".

The extension now places the proof of authorization, and your first scan
starts. The result appears in the module a few minutes later.

### Key outside the database

Instead of entering the key in the module, you can set it as an environment
variable: `UTKIEK_SITE_KEY_<IDENTIFIER>`, where the identifier of the website
is written in upper case and every other character than letters and digits
becomes an underscore (website `my-site` → `UTKIEK_SITE_KEY_MY_SITE`). With a
single website `UTKIEK_SITE_KEY` works as well.

### Keeping the status and the badge up to date

The module and the dashboard widget fetch the status when it is older than an
hour. For everything that should stay current while nobody is logged in,
above all the badge, run the console command regularly:

    vendor/bin/typo3 utkiek:refresh

Either as a task of the scheduler ("Execute console commands") or as a cron
job, for example once an hour. Without it the badge disappears two days after
the last update, so that it never shows a result nobody confirmed.

### Badge

The content element and the TypoScript object need the TypoScript of the
extension. Add the site set "Utkiek badge" (`utkiek/badge`) to the website,
or include the static template "Utkiek badge" in the TypoScript record of the
website. A TypoScript record that clears the setup also clears site sets;
use the static template there.

    lib.utkiekBadge.align = center
    <f:cObject typoscriptObjectPath="lib.utkiekBadge" />

## Limits of version 1.0

- If the base of a website lies in a subdirectory (`https://example.com/portal/`),
  the extension cannot place the proof on the start page of the domain. Use
  the DNS record from the Utkiek portal in that case.
- If a website has languages on different domains, the extension connects
  the domain of the base of the site configuration.
- A cache in front of TYPO3 that delivers the start page without asking
  TYPO3 keeps showing the old page. The verification file is not affected.

## External service

This extension connects to the service Utkiek, operated by 0xCC. Nothing is
sent until a website key is entered. After that, your server sends requests
to `https://utkiek.eu/api/site/v1/`: when an administrator opens the module
or the dashboard and the stored status is older than an hour, when the
console command `utkiek:refresh` runs, when you select "Scan now", "Check
proof now", "Update status" or "Disconnect", and after a change to the
installed packages (at most once every six hours, can be switched off).

Each request transmits the website key, the address of the website and the
version of the extension. Data of your visitors is not transmitted.

If the badge is switched on in your Utkiek account, your server also fetches
its image from `https://utkiek.eu/api/badge/`. The badge links to its
verification page on utkiek.eu; a visitor's browser contacts Utkiek only
after a click on that link.

- [Terms of service](https://utkiek.eu/agb)
- [Privacy policy](https://utkiek.eu/datenschutz)

## Uninstalling

Select "Disconnect" in the module first: that revokes the key at Utkiek and
removes the proof. Removing the extension without it leaves the key valid
until you revoke it in the portal. The table `tx_utkiek_connection` and the
field `tt_content.tx_utkiek_align` are removed by the database analyzer of
TYPO3.

## Licence

GPL-2.0-or-later, see LICENSE.txt.
