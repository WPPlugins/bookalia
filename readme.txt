=== Bookalia ===
Contributors: bookalia
Tags: booking, appointments, scheduling, calendar, salon
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.9.13
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take bookings on your website. Services, your hours, customers and a clean admin that works on your phone.

== Description ==

Bookalia is a booking plugin for anyone who sells time: salons, spas, studios, coaches, tutors, clinics and more. Set your services and hours, and customers book a time that suits them. It is complete on its own, with no limits that run out and no trial.

= What you get =

* **Quick setup** in your language, ready in about 2 minutes.
* **Services** with categories, prices, lengths and simple extras.
* **Your hours,** breaks, days off and one address.
* **Bookings** in a list and a day, week and month calendar.
* **Customers** with notes, groups and CSV import and export.
* **Booking form** on any page with [bookalia_form], blocks and page builder elements.
* **Customer accounts** to see, move and cancel bookings.
* **Emails and reminders** with your logo and colours.
* **Payments** at the shop, or online with your own Stripe or PayPal.
* **Invoice PDF and QR code** for every booking.
* **Google Calendar sync** with your own Google account.
* **AI assistant** that only reads, with your own API key.
* **Ready for your language:** every word can be translated, with right-to-left layouts and light or dark mode.
* **Private by design:** nothing connects to other servers until you set it up.

= Bookalia Pro =

[Bookalia Pro](https://getbookalia.com/pricing/) adds a team, deposits, coupons, SMS and more, in one plugin with no add-ons to buy.

== Installation ==

1. In your WordPress admin, go to Plugins, then Add New, and search for Bookalia.
2. Install and activate it. You can also upload the plugin zip from Plugins, Add New, Upload Plugin.
3. Open Bookalia in the admin menu. The setup guide opens by itself.

= Set it up in a few minutes =

1. Pick your language and your kind of business. Bookalia fills in fitting words, booking rules and opening hours. You can change all of it later.
2. Add your business name, email and address, then your opening hours.
3. Set when people can book (how soon before, how far ahead, until when they can cancel).
4. Add your first services with their length and price.
5. Choose how people pay: at your place, or online with your own Stripe or PayPal account (Settings, Payments).
6. Finish. The booking pages (Book, My account, Log in and more) are on your site already: Bookalia makes them when you activate it. You can also put the booking form on any page with the [bookalia_form] shortcode, the block or the Elementor widget.

Then make a test booking on the Book page. It shows up in the Bookalia calendar, and the confirmation email goes out. You can change everything from the guide later in Bookalia, Settings.

== Frequently Asked Questions ==

= How do I report a security problem? =

Please tell us privately at hello@getbookalia.com (subject "Security") or with the contact form on getbookalia.com. Do not post it in the support forum. We reply within 3 working days. See SECURITY.md in the plugin folder.

= Is Bookalia free? =

Yes. Bookalia is free and open source (GPLv2 or later). It has no limits that run out and no trial.

= Can I have more than one staff member? =

Bookalia is made for one person: you. A team with more staff, staff logins and shifts for each person is in Bookalia Pro.

= Does it work on my phone? =

Yes. The whole admin works on a phone, so you can check and change bookings anywhere. Add it to your home screen as an app and turn on notifications to get alerts about new, moved and cancelled bookings, also when the app is closed. On iPhone this needs iOS 16.4 or later.

= Does Bookalia send my data anywhere? =

Not by itself. Fonts and scripts are inside the plugin, except Stripe's own card script when you turn on Stripe. Stripe, PayPal, GeoNames, Google Calendar (and getbookalia.com for its easy connect, and for Send to Bookalia when you press it) and the AI assistant (WordPress AI, or Claude, Gemini, ChatGPT, Doubao or Grok) only connect after you set them up with your own keys or account. The same goes for phone reminders, Gmail or SMTP sending, calendar links and the leaked password check. See External services below for every one.

= Can I import my customers? =

Yes. Go to Customers, tap Import and pick a CSV file. Bookalia matches the columns for you and shows what will happen before anything is saved.

= Which page builders does it work with? =

Every part works with shortcodes in any theme. You also get a Bookalia group of blocks (with ready-made patterns) in the block editor, widgets in Elementor, elements in WPBakery and modules in Divi (Divi 4, and Divi 5 in its compatibility mode). In Visual Composer and Brizy, add their Shortcode element and paste a Bookalia shortcode. Each builder part only loads when that builder is active.

= Do I have to use the AI assistant? =

No. It stays off until you pick a provider. On WordPress 7.0 or later you can pick WordPress AI, which uses the AI provider you set up in WordPress under Settings, Connectors. Or pick Claude, Gemini, ChatGPT, Doubao or Grok and add your own API key. You pay that company for what you use. Google's Gemini API has a free tier with daily limits.

= My changes do not show on the website. What do I do? =

Bookalia works with the cache tools on your site. When you save something that shows on the website, Bookalia asks your cache tools to clear, and the booking form always loads the newest settings when it opens. To clear everything by hand, open Bookalia in the black top bar and choose Clear cache. Bookalia also asks speed tools not to delay its booking form scripts, and Tools, Site Health tells you if one still does.

= How do I get help with a problem? =

Go to Settings, Help and support and press Download support file. It has your site address, versions (WordPress, PHP, database, theme and active plugins), time zone, language, Bookalia settings, modules, record counts, recent errors and debug log lines, failed and waiting background jobs, recent failed emails (address partly hidden) and failed payments (amount and booking number), calendar sync errors and past fixes. Passwords and secret keys are always removed, and the file never leaves your site until you send it to us at getbookalia.com. If the problem is in your settings or records, we may send you a fix file. Apply it in the same place: you see every change first, and Undo puts your old values back. A fix file can only change Bookalia settings and records, never code, and Bookalia refuses any file we did not sign.

= Does Bookalia work with WordPress Multisite? =

Yes. Works with WordPress Multisite: network activate it, and each site gets its own bookings. Every site has its own tables, settings, hours, services, customers and bookings, and new sites are set up for you. When a site is deleted, its Bookalia data goes with it. You can also turn Bookalia on for single sites only.

= Which shortcodes are there? =

[bookalia_form] (the booking form), [bookalia_button], [bookalia_services], [bookalia_portal] (My account), [bookalia_login], [bookalia_register], [bookalia_reset_password], [bookalia_account] (the account icon), [bookalia_confirmation], [bookalia_reschedule], [bookalia_cancel], [bookalia_business_info] and [bookalia_link_page]. Bookalia makes the pages that need them when you activate it. Each one is also a block and an Elementor widget.

= How do my customers sign in and change their bookings? =

On the My account page, with their password or a 6 digit code sent to their email (Settings, Customer login). There they see, move and cancel their bookings, and change or download their details. Every booking email also has links to see, move or cancel that one booking, with no sign in.

= Does Bookalia make WordPress users? =

Only for customers who want an account, so they can sign in to My account. A customer account is a WordPress user with Bookalia's customer role, which can only read and change its own profile: it cannot change your site. When a customer makes the account, they first prove the email, with a 6 digit code on the Register page or by opening the link in the account email. You can also make a login yourself on the customer's page, if you are allowed to add WordPress users. You can turn off the Register page in Settings, Customer login. Anyone who can change the site, like you and other WordPress admins, signs in on the WordPress login page instead.

= How do I connect Google Calendar or my own email sending? =

Settings, Apps, Calendar sync connects your own Google account for two way sync. Settings, Emails, Email sending sets the sender name and address, and an SMTP server or Gmail if you want one. Both stay off until you set them up.

= Where is the source code of the admin app? =

The readable source is in the plugin folder, in admin-app/src, front-app/src and blocks-app/src. Run npm install and npm run build to build it again.

== External services ==

Bookalia connects to no outside service by itself. Each service below is optional and only connects after you turn it on or press its button. Fonts and scripts are inside the plugin, except Stripe's own card script when you turn on Stripe.

**Stripe (card payments).** After you turn on Stripe in Settings, Payments and add your own keys. When a customer pays with Stripe, Bookalia sends it the amount, currency, service name, date and time, booking number and the customer's email. Only the booking form (in the popup, once it opens), the customer account and the card payment page load Stripe's script from js.stripe.com, never pages with a sign in or booking link in the address. The card details go straight from the customer's browser to Stripe, which may collect device details to prevent fraud. Or the customer is sent to Stripe's payment page. Bookalia then asks Stripe if the payment went through. "Check keys" asks for your balance to test the keys. With a webhook and its signing secret saved, Stripe tells your site about payments and refunds. [Services Agreement](https://stripe.com/legal/ssa), [Privacy Policy](https://stripe.com/privacy).

**PayPal.** After you turn on PayPal and add your own keys. Bookalia sends PayPal your site name, the amount, currency, service name, date and time and booking number, sends the customer to PayPal to approve, then asks PayPal to take the payment. "Check keys" asks for an access token. [User Agreement](https://www.paypal.com/legalhub/useragreement-full), [Privacy Statement](https://www.paypal.com/myaccount/privacy/privacyhub).

**AI assistant.** Off until you pick a provider on the AI assistant page. Each time you ask something, Bookalia sends that one provider your question, the chat so far, your business name, date and time zone, and the bookings, customers, services and free times it looks up to answer. That can include a customer's name, phone number, email, birthday, note, groups, tags, visits and total spent, today's booking totals, staff names and locations. It also sends your admin language, the ways to pay that are on, and links to your admin screens (they hold your site address). Nothing is sent unless you ask.

* **WordPress AI** (WordPress 7.0 or later): Bookalia uses the AI Client inside WordPress, so the request goes to the AI provider you set up in WordPress under Settings, Connectors, with the key saved there. That provider's terms and privacy policy apply.
* **Claude by Anthropic** (api.anthropic.com), with your own key: [Commercial Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy Policy](https://www.anthropic.com/legal/privacy).
* **Gemini API by Google** (generativelanguage.googleapis.com), with your own key. On its free tier Google may use what is sent to improve its products. [Gemini API Terms](https://ai.google.dev/gemini-api/terms), [Privacy Policy](https://policies.google.com/privacy).
* **OpenAI API** (api.openai.com), with your own key, storage turned off: [Services Agreement](https://openai.com/policies/services-agreement/), [Privacy Policy](https://openai.com/policies/privacy-policy/).
* **Doubao by ByteDance**, with your own key, only in the region you pick. Outside China, BytePlus ModelArk (ark.ap-southeast.bytepluses.com): [Terms](https://docs.byteplus.com/en/legal/docs/terms-of-service), [Privacy Policy](https://docs.byteplus.com/en/legal/docs/privacy-policy). In China, Volcano Engine Ark (ark.cn-beijing.volces.com): [Terms](https://www.volcengine.com/docs/6256/64903), [Privacy Policy](https://www.volcengine.com/docs/6256/64902).
* **Grok by xAI** (api.x.ai; the company is now called SpaceX Super Intelligence, and x.ai/legal opens these same pages), with your own key, storage turned off: [Enterprise Terms](https://spacexsi.com/legal/terms-of-service-enterprise), [Privacy Policy](https://spacexsi.com/legal/privacy-policy), [Data Processing Addendum](https://spacexsi.com/legal/data-processing-addendum).

**Google Calendar sync.** After you press Connect in Settings, Apps, Calendar sync and sign in to your own Google account. The access tokens stay on your server. For each booking that is made, moved or cancelled, Bookalia sends Google an event for the calendar you picked: by default the service, customer name, phone, email and note, extras, booking code, manage link, place and times. You choose what the event shows. With "Add the customer as a guest", Google gets the customer's email and emails them the invite. Every 5 minutes, and on Sync now, Bookalia reads the times, Free or Busy mark and status of events in the calendars you picked, to block busy times. Titles of your other events are not read. Disconnect stops it and asks Google to remove the access. [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy), [API Services User Data Policy](https://developers.google.com/terms/api-services-user-data-policy).

**Bookalia connect service (getbookalia.com).** Only for the easy way to connect Google Calendar, not when you use your own Google keys. When you press Connect, your site sends getbookalia.com its address and gets a site ID and key. Your browser goes through getbookalia.com to Google to sign in, and getbookalia.com holds the tokens for at most 5 minutes until your site collects them. About once an hour while syncing, your site sends its site ID, address and Google refresh token to get a new access token. getbookalia.com keeps no tokens and never sees your bookings or events. [Terms](https://getbookalia.com/terms/), [Privacy Policy](https://getbookalia.com/privacy/).

**Send with Gmail.** After you add your own Google Cloud OAuth client in Settings, Emails and press Connect Gmail. Each email the site sends (addresses, subject, text and attachments) goes to Google to deliver. Bookalia only asks for the right to send email and read your account's address. Disconnect asks Google to remove that access. Same Google terms and policies as above.

**Other calendars that block time.** After you paste a calendar link (iCal or ICS, for example from iCloud or Outlook). Your server downloads that link when you add it, at most every 15 minutes, and on Sync now. No customer details and no site address are sent; that server only sees your server's internet address, as with any download. Only event times are kept. The terms of the service that gives you the link apply, for example Apple: [Terms](https://www.apple.com/legal/internet-services/icloud/), [Privacy Policy](https://www.apple.com/legal/privacy/); Microsoft: [Services Agreement](https://www.microsoft.com/servicesagreement), [Privacy Statement](https://privacy.microsoft.com/privacystatement).

**GeoNames (address suggestions and time zone).** After you turn it on in Settings, Apps and save your own free GeoNames username. While someone types in an address field, your server sends secure.geonames.org the last part typed (a suburb or postcode), your country filter and your username. Detect time zone sends the address, then its map position. Visitors' browsers only talk to your site, and names, emails and phones are never sent. Answers are kept for a week. Place data is from GeoNames under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). [Terms and data licence](https://www.geonames.org/export/), [About GeoNames](https://www.geonames.org/about.html). GeoNames publishes no separate privacy policy.

**Pwned Passwords.** After you turn on "Refuse leaked passwords" in Customer login settings. Bookalia sends api.pwnedpasswords.com only the first 5 characters of the SHA-1 hash of a new customer password, never the password, and checks the match on your site. [Terms of Use](https://haveibeenpwned.com/TermsOfUse), [Privacy](https://haveibeenpwned.com/Privacy).

**Push notifications and app reminders.** After you, another WordPress admin or a customer presses "Turn on notifications" (or "Turn on reminders") and allows it in their browser. Your site then sends alerts through the push service of that browser: Google (Chrome), Apple (Safari), Mozilla (Firefox) or Microsoft (Edge). Each message is encrypted so only the device can read it, and holds the alert text (for example a customer's name, service and time) and a link. The service sees your site address (push services ask for a contact), the device's push address, the time and the size. No account is needed. Google: [Terms](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy). Apple: [Terms](https://www.apple.com/legal/internet-services/terms/site.html), [Privacy Policy](https://www.apple.com/legal/privacy/). Mozilla: [Terms](https://www.mozilla.org/about/legal/terms/services/), [Privacy Notice](https://www.mozilla.org/privacy/websites/). Microsoft: [Terms](https://www.microsoft.com/servicesagreement), [Privacy Statement](https://privacy.microsoft.com/privacystatement).

**Add to Google Calendar and Directions buttons.** Shown to customers after booking and in emails, and as a map link on a booking in the admin. Only when someone taps one, their browser opens Google Calendar with the booking's service, business name, time, booking code and address, or Google Maps (Apple Maps on Apple devices) with the address. Google: [Terms](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy). Apple: [Maps terms](https://www.apple.com/legal/internet-services/maps/), [Privacy Policy](https://www.apple.com/legal/privacy/).

**Bookalia support (getbookalia.com).** Only when you press Send to Bookalia in Settings, Help and support, after ticking the box that says what is sent: your message, the name and email you typed, your site address and your Bookalia, WordPress and PHP versions. If you choose to add your support file, it is sent too: your site address, WordPress, PHP and database versions, theme, active plugins with their versions, time zone, language, memory limit and debug setting, Bookalia settings with every password and key removed, modules, record counts, recent errors and debug log lines, failed and waiting background jobs, recent failed emails (address partly hidden) and failed payments (amount and booking number), calendar sync errors, past fixes and, only if you tick it, sample records: your last 50 bookings and services and the records of who works there and where, with names, emails, phones and addresses replaced. [Terms](https://getbookalia.com/terms/), [Privacy Policy](https://getbookalia.com/privacy/).

**Your SMTP server.** When you turn on Send with SMTP, your site sends its emails through the mail server you type in.

The phone app and its service worker run from your own site and send nothing elsewhere.

== Bundled libraries ==

* [Dompdf](https://github.com/dompdf/dompdf) (LGPL-2.1) makes the invoice PDF.
* [BaconQrCode](https://github.com/Bacon/BaconQrCode) (BSD-2-Clause) makes the booking QR codes.
* [Action Scheduler](https://actionscheduler.org/) (GPL-3.0) runs reminders in the background.
* [jsQR](https://github.com/cozmo/jsQR) (Apache-2.0) reads booking QR codes on the Check in screen in browsers without their own QR reader. Its licence is in assets/licenses/jsqr.txt.
* Dompdf's own parts: [php-font-lib](https://github.com/dompdf/php-font-lib) (LGPL-2.1 or later), [php-svg-lib](https://github.com/dompdf/php-svg-lib) (LGPL-3.0 or later), [HTML5-PHP](https://github.com/Masterminds/html5-php) (MIT) and [PHP CSS Parser](https://github.com/MyIntervals/PHP-CSS-Parser) (MIT).
* The PHP libraries above, except Action Scheduler, are in vendor-prefixed. Their code is only changed to use our own namespace, so they never clash with another plugin's copy.
* [DASPRiD Enum](https://github.com/DASPRiD/Enum) (BSD-2-Clause), used by BaconQrCode.
* [dnd kit](https://github.com/clauderic/dnd-kit) (MIT) lets you drag items into order in the admin. Its licence is in assets/licenses/dnd-kit.txt.
* [Simple Icons](https://simpleicons.org/) (CC0 1.0) gives the small app logos on the Apps screen.
* [DejaVu Sans](https://dejavu-fonts.github.io/) (free font licence, based on Bitstream Vera) is the font inside the invoice PDF. Its licence is in assets/licenses/dejavu.txt.
* sRGB2014 colour profile from the [International Color Consortium](https://www.color.org/), part of Dompdf. Its licence is next to the file.
* [Plus Jakarta Sans](https://github.com/tokotype/PlusJakartaSans) (SIL Open Font License 1.1) is the heading font. Its licence is in assets/fonts/OFL.txt.

QR codes and invoices are made on your own server. Nothing is sent to another service. The Check in screen reads QR codes with the phone camera inside the browser, and no picture leaves the device.

== Screenshots ==

1. The dashboard: today in numbers and what needs your attention.
2. The calendar with day, week and month views.
3. Bookings list with statuses.
4. Services with categories and simple extras.
5. Customers with CSV import and export.
6. The booking form on your website.
7. Booking form and portal settings with a phone preview.

== Changelog ==

= 0.9.13 =
* Bookalia now works with one calendar and one business address all the way through, the way it is meant to.
* Safer rights for helpers: connecting a calendar, choosing the AI provider, changing booking messages and who gets copies, a customer's email, payment settings, joining customers and how long customers are kept now need the matching right, not only the right to change settings.
* A service hidden from the website gives no price to visitors.
* Links and downloads also work on sites with plain permalinks.
* A booking that costs nothing is saved as paid.
* Phone reminders and test emails have a limit on tries.
* Extras: "Least they can add" now works on the booking form. The first press adds that many.
* A booking keeps the length it was made with, also when you change the service later.
* A booking also keeps its price and extras when you only change its note or time, and it can still move after its service was switched off.
* Bringing a cancelled booking back sends the confirmed email, not the new time email.
* A booking that moves to a new time gets its reminder again.
* The Day view shows bookings at the same time side by side.
* Bringing in a Bookalia file also brings the services' own hours and days off, and new services can be booked straight away.
* Lists and the calendar always show the days and filters you picked last, also on a slow connection.
* The support file leaves out the answers customers gave on the booking form.
* A guest on the booking form sees the name they typed, never a saved customer's name. The booking link page shows days off as Closed, without their name.
* Online payments: pressing Pay again right after going back works, a payment service that does not answer no longer frees the time early, and a late payment never brings back a booking you cancelled.
* Categories: "Show on the booking page" now really hides the category's services from the website. If you turned it off for a category before, check it is what you want.
* Payments refunded in part: the dashboard and the Payments page count what you kept as income, and only the part that went back as a refund. One payment is never counted twice.
* Calendar links: repeating events like "the last weekday of the month" block the right days.
* The booking link page shows days off that repeat every year. New customer numbers leave out deleted customers. Bringing in the same file twice no longer adds customers without an email again.
* Card payments in Ugandan shillings, and PayPal in Hungarian forints and Taiwan dollars, use the right amounts.
* My account: the Payments tab shows only money that was really paid, and says when it was refunded. When a list can not load, there is a Try again button.
* Setup wizard: trying again after a problem no longer adds the same service twice.
* A new time zone or address in Business details is now also used for booking times, emails and the booking link page.
* Customer accounts: when someone confirms their email for the first time with a code, an old password that was set before that stops working.
* A guest who only types an email can no longer turn on offers and news for a customer who is already saved.
* Emails leave out a button that has nowhere to go, like "Leave a review" without a review link. Email codes never go to a copy address.
* When you confirm a booking that still waits for the email check, the customer gets the confirmed email.
* The dashboard shows the right day in New Zealand and other places far ahead of UTC.
* The calendar opens a cancelled booking when you tap it.
* Invoices opened by a helper who may only look at bookings leave out the private booking link.
* Online payments: opening the payment page of a normal booking and leaving it no longer frees its time or cancels it. Giving back a second payment by mistake leaves the booking paid. A payment that comes in after the time went to someone else never makes a double booking, PayPal takes no money for it, and you get an email. A booking that was never paid also leaves your Google Calendar.
* Google Calendar: a change made in Bookalia that Google does not have yet is sent again, and is never undone by the older event in Google. One booking that waits no longer holds up the others.
* A guest who has not confirmed their email can not move the booking first.
* The WordPress tools to export and erase personal data cover every customer with that email. New bookings save faster on sites with many planned reminders.
* Booking statuses, the review link, app reminders, debug logs and going back from a business type now also need the right to change bookings.
* Features page: Stripe, PayPal and Google Calendar show if they are connected, in place of a switch that did nothing.
* Automatic clean up also covers old customers who only left a phone number.
* Setup opened again later shows your own hours and payment choice, and only saves what you change. Hours: an open day off or special day form is saved too.
* A price typed by hand shows as its own line on the booking.
* Clear messages with Try again when a list, a customer or the categories can not load.
* Deleting Bookalia together with its data also removes its marks from the pages it made.
* Settings that changed nothing are gone or work now: "Earliest booking" reaches your services, and the Elementor styles for the booking form, the booking link page, the confirmation and the account icon change those parts.
* A price like 12,50 is read as 12.50 when you change the price of a booking.
* A mobile number typed on the booking form never leads to another person's record. A signed in customer always keeps their own.
* Paying on the first of two open payment pages is found and counted. No second payment starts while one is being checked.
* The password of your email server is saved locked. Deleting a customer's personal details also takes them out of saved assistant chats.
* A cancelled or unpaid booking no longer says a confirmation is on its way.
* The booking form shows the description of the open category and of each extra.
* Bringing in a Bookalia file keeps each booking with its own customer, also when people share a mobile number.
* An email leaves out a detail it does not have, and no longer shows its name in brackets.

= 0.9.12 =
* Booking popup: parts of the booking form that add-ons load now come along in the popup too, so a place or other choice a Book button brings is kept and free times show.

= 0.9.11 =
* Safer sign in: a new account, and signing in after a booking, now need a 6 digit code sent to your email. Bookings under an email only open in an account that confirmed that email. Someone who already had a website login confirms their email once with a code in My account.
* Accounts made from a booking: the email has a link to set a password, and the WordPress account is only made when that link is opened. Booking links in emails stop working 60 days after the visit, and payment pages get a one time return key instead of the booking link.
* You and other WordPress admins sign in on the WordPress login page, not the customer login form.
* Settings, Website look: the free-form CSS box is gone. Colours, fonts and corners are still there. Add your own CSS in your theme (Appearance, Customize, Additional CSS).
* AI assistant: new WordPress AI choice (WordPress 7.0 or later). It uses the AI provider you set up in WordPress under Settings, Connectors, so no key is saved in Bookalia.
* Translations now come from translate.wordpress.org.
* Bookalia keeps its own secret key. Keys saved with an older version, like Stripe or PayPal keys, may not open after the update. If one stops working, add it again in Settings (for payment keys: Settings, Payments).
* Private files (imports and logs) moved to uploads/bookalia/private.
* The Bookalia menu sits lower in the admin menu.
* Needs WordPress 6.9 or later. Background tasks use Action Scheduler 4.2.0.

= 0.9.10 =
* Booking rules: Mark visits completed automatically. Confirmed, arrived and in progress visits turn Completed a set time after they end (right away up to 24 hours, default 1 hour), through the normal status change, so the usual emails go out. Off by default. Optional: only when paid in full. Only visits that ended in the last 7 days; pending, waiting for email, cancelled, no-show and custom statuses are never changed. The history says "Marked completed automatically".

The full list of changes in every version is in changelog.txt.

== Upgrade Notice ==

= 0.9.13 =
Safer rights for helpers, and safer customer sign in with emailed codes. Needs WordPress 6.9. If your Stripe or PayPal keys stop working after updating, add them again in Settings, Payments.
