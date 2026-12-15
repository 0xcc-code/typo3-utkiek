..  _start:

======
Utkiek
======

:Extension key:
    utkiek

:Package name:
    utkiek/utkiek

:Version:
    |release|

:Language:
    en

:Author:
    Utkiek

:License:
    This document is published under the
    `Creative Commons BY 4.0 <https://creativecommons.org/licenses/by/4.0/>`__
    license.

----

Shows which cookies, trackers and external fonts your website loads and
tells you when that changes. Connects a TYPO3 website to the service
`Utkiek <https://utkiek.eu/typo3-website-check>`__.

The scan runs on the servers of Utkiek, not in TYPO3. The extension contains
the connection only and needs an account at utkiek.eu.

..  contents::
    :local:

Installation
============

..  code-block:: bash

    composer require utkiek/utkiek
    vendor/bin/typo3 extension:setup

Without Composer, install the extension `utkiek` in the Extension Manager.

Connecting a website
====================

#.  Open the module :guilabel:`Site Management > Utkiek`. With several
    websites in the installation, choose the website at the top.
#.  Select :guilabel:`Create account`, register with the website and confirm
    the email address.
#.  In the Utkiek portal, open the domain, go to "Einstellungen" and select
    "Website-Schlüssel erzeugen". Copy the key.
#.  Paste the key in the module and select :guilabel:`Connect`.

The extension then places the proof of authorization: a meta tag on the start
page of the website and the file
:file:`/.well-known/utkiek-verification.txt`. Neither TypoScript nor a change
to the site configuration is needed.

The key can also be set as an environment variable
`UTKIEK_SITE_KEY_<IDENTIFIER>` (identifier of the website in upper case, other
characters than letters and digits as underscore). With a single website
`UTKIEK_SITE_KEY` works as well.

Result
======

The module shows the traffic light, what changed since the previous scan,
every open finding of the last scan and the detected third-party services.
Each finding links to its details in the Utkiek portal. With the system
extension Dashboard installed, the widget :guilabel:`Utkiek` shows the same in
short.

Console command and scheduler
=============================

..  code-block:: bash

    vendor/bin/typo3 utkiek:refresh

Fetches status, findings and the image of the badge for all connected
websites and looks for changes to the installed packages. Set it up as a
scheduler task :guilabel:`Execute console commands` or as a cron job, for
example once an hour. The extension works without it; the status is then
fetched when an administrator opens the module or the dashboard. The badge
needs the command in practice: it disappears two days after the last update.

Badge
=====

The image of the badge is stored in the database and printed as a data URI,
so the browser of a visitor does not contact Utkiek.

#.  Add the site set :guilabel:`Utkiek badge` (`utkiek/badge`) to the website,
    or include the static template :guilabel:`Utkiek badge` in the TypoScript
    record of the website.
#.  Add the content element :guilabel:`Utkiek Badge`, or use the TypoScript
    object in your template:

..  code-block:: typoscript

    lib.utkiekBadge.align = center

..  code-block:: html

    <f:cObject typoscriptObjectPath="lib.utkiekBadge" />

Scan after changes
==================

The extension remembers a fingerprint of the TYPO3 version and the active
packages with their versions. When it changes, it asks Utkiek for a scan, at
most once every six hours. Whether the scan starts depends on the plan. It
can be switched off in the settings of the module.

External service
================

Nothing is sent until a website key is entered. After that the server sends
requests to `https://utkiek.eu/api/`. Each request transmits the website key,
the address of the website and the version of the extension. Data of visitors
is not transmitted, and nothing is loaded from Utkiek in a browser.

Limits
======

*   A website whose base lies in a subdirectory cannot carry the proof; use
    the DNS record from the Utkiek portal.
*   A website with languages on different domains is connected with the
    domain of its base.
