# Chisimba Wild · Viewing Potentially Dangerous Animals

## Android v1 · standalone

The Android app is the public product. No Chisimba installation, enrolment,
server, account, job or API is required. The phone packages the shared journal
screens and illustrations. Its separate entry page blocks network requests.
Android WebView holds the local profile, draft, signing key and signed records.
Only the person using the phone supplies the name. Export regularly. Uninstall
or clear storage and records are lost, even when the purchase is restored.

Use Settings to configure a recipient and add a weekly 17:00 event in the
device calendar. Save the event and choose its notification there. Edit or
cancel it in Calendar. Journal opens the Android share sheet with a self-contained HTML
attachment. Select a mail app, verify the address and send. Save PDF through
Android Print. Neither action sends data to Chisimba.

### Two signatures on one device

Sign the reviewed walk with a finger or stylus. Select Facilitator sign-off
immediately or return via the pending count. The facilitator reviews just that
walk, confirms their name, optionally writes feedback and signs. This screen
hides navigation for convenience, not as a security lock. Stay with the device.
The original signed data stays unchanged. A second device signature binds
feedback, name, time and ink to its digest. Both records are checked on load.
A device signature checks integrity against a locally supplied key. It cannot
independently identify the people signing. Pre-1.0.2 walks retain the original
device signature and can receive approval without retroactive learner ink.
PDFs and HTML attachments include the available handwriting. Treat exports
as sensitive. A future connected course could use authenticated facilitator
approval from another device against the exact learner-signed version.

### Build and distribution

Use JDK 21, Gradle 8.14.3 and Android SDK 36. From `android/` run
`gradle assembleDebug bundleRelease lintDebug`. Debug APKs are for local
testing only. Sign the release AAB with the Play upload key outside Git.
Confirm the package name `org.chisimba.wild` before first upload.

1. Create a free app on Play Console and one non-consumable, permanent buy
   product `wild_lifetime` priced at ZAR 100 in South Africa. Prices shown in
   the app come from Play. No subscription, automatic charge or rental.
2. One calendar month runs from first launch using the device date. After
   expiry, read and export remain available. Purchase and restore use Play
   Billing 9.1.0. Only a purchased product unlocks writing. Acknowledgement
   is retried on successful ownership refresh. Cached access works offline.
   This client-only trial can reset with app data. It is not fraud-resistant.
3. Before distribution, test on an Android phone through Play internal testing
   with licence testers, including pending, cancelled, purchased, refunded,
   offline and restored states. Confirm reminder, email attachment, print,
   storage, keyboard dictation and backup behaviour. Complete Play listing,
   privacy and data safety review. Never test checkout with real funds.
4. EcoTraining sponsorship is conditional future work. After adoption, use
   verified institutional eligibility for complimentary access and enable
   optional course features separately. Never infer eligibility from a name
   or a typed email. No student records upload automatically in this build.

From this module, run the calendar tests with
`javac -d /tmp/wild-tests tests/TrialTest.java android/src/main/java/org/chisimba/wild/Access.java`
and `java -cp /tmp/wild-tests org.chisimba.wild.TrialTest`.

## Optional hosted edition · separate from Android

Install **fieldlogbook** through the Module Catalogue. Open
`index.php?module=fieldlogbook` while signed in. Serve the standard
`packages/fieldlogbook/resources/` path and Chisimba Reborn stylesheet on the
application origin over HTTPS, including the manifest, service worker and icons.
Use a personal browser profile. After one connected launch, install through the
browser's Add to Home Screen or Install menu. Increment the cache version in
`resources/sw.js` when changing the offline shell.

### Hosted field use

One draft per account and browser. Enter a single role and same-day times.
Select each encounter separately, including repeat sightings of a subgroup.
The dashboard counts sightings, not individual animals. No competency is inferred.
The keyboard provides dictation where supported. No audio, photographs or
coordinates are collected by the app.

Drafts and pending signed entries persist in local browser storage, accessible
to anyone using that browser profile, including after logout. Never clear site
data before syncing. Start online to switch accounts. The installed shell opens
offline for the last connected account. Reopen online to upload. Only synced
entries appear in the printable portfolio and weekly email.

Signing uses a non-exportable browser RSA key in IndexedDB. The server checks
the signed JSON against the submitted public key, account and display name.
The key is self-issued, with no independent identity or biometric verification.
The timestamp is device time. The server retains the original envelope. The
printed reference is a truncated SHA-256 digest of the entry, not a portable
signature. Obtain facilitator sign-off and final assessment on paper.
Signed records are immutable in v1. Check the preview carefully.

### Hosted weekly delivery

Off by default. Configure the site's sender address and mail service. Run the
following once daily as the application account from the installed app root,
for example at 17:00 South African time.

    php packages/fieldlogbook/scripts/deliver.php

The job uses Africa/Johannesburg weekdays. It sends the full journal as HTML
to the single configured address. No PDF is attached. A claimed delivery is
not automatically retried that day, including after an ambiguous provider
failure. Monitor exit status and the site mail service's message size limits.
Journal → Print / Save PDF uses the browser print dialogue.

### Hosted verification

With the sibling framework checkout and a private disposable MariaDB server
containing an empty wild_test database, run from this module directory

    WILD_TEST_SOCKET=/path/to/test.sock php tests/journal.php

The fixture uses the socket's root account and optional WILD_TEST_PASSWORD.
It refuses an existing journal table, removes its own table and mocks mail.
For a browser check, launch online, go offline, reload, capture a draft, reload
again, sign, reconnect and verify one synced walk. Check the PDF summary,
report and blank facilitator line. Test weekly settings with a mail sink.
