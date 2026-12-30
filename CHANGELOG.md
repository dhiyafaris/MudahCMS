# Changelog / Log Perubahan

Jump to language / Pilih bahasa:
- [English](#english)
- [Bahasa Melayu](#bahasa-melayu)

Older releases: see [GitHub Releases](https://github.com/dhiyafaris/MudahCMS/releases).

---

<a id="english"></a>
## English

### v1.1.9 — Backups Outside Your Hosting and a Trash

**Copies outside your hosting**
- Your site can send a locked copy of its data to your Telegram chat, your own Dropbox, or both, every day. Turn it on in **System & Backup > Copies Outside Your Hosting**.
- The copy holds pages, articles, orders, messages, settings, themes and add-ons. Dropbox also gets your photos and keeps the last 30 copies. Telegram doesn't get photos, and its bots can't send files over 50 MB.
- **Save the recovery code outside your website.** It's the only thing that opens the copies. If you lose both the site and the code, nobody can open them.
- To bring a site back, install Mudah CMS and use **Restore a Backup** with the `.locked` file and its code, or connect the same Dropbox and click **Restore from Dropbox**, which can bring the photos back too.
- If your site moves to another address, the copies pause until you turn them on again there. The dashboard tells you. This keeps a test copy of a site from sending its data over the real one's.
- If you use one Dropbox for several sites, each site gets its own folder. Anyone who can manage Dropbox on one of those sites can also see the copies of the others.
- The daily backup saved on your hosting now runs after ordinary visits too, so on most hosts it no longer waits for someone to open the admin.

**Trash**
- Deleted pages, articles and products wait in a **Trash** for 30 days. When you put one back, it returns hidden, so you choose when visitors see it again.
- Only a Super Admin can delete something forever before the 30 days are over.
- Photos don't go to the Trash, and things deleted before this version can't be brought back.

**Easier to use**
- **Photos in your text:** click a photo in the editor to make it small, medium or full width, and to put it on the left, in the centre or on the right. It works in articles, pages and the Page Builder.
- **Products:** if visitors can't see your products on any page yet, the Products screen tells you and lists the steps. Once they can, it links to the page.
- **Media Library:** tick several photos, or the whole page, and delete them together. If any are still used somewhere, you see where before anything is deleted.
- **News:** the articles section is now called **News** instead of "News & Blog". If you chose your own name for it, that stays.
- **CMS guide:** chapters open one at a time, and searching opens the ones that match. Super Admins also get links to the wiki.
- Site Settings, System & Backup, Design & Colors and AI Studio have a row of buttons at the top that jump to each part of the page.

**Fixes**
- Photos inside articles and pages now load a smaller copy where that is enough. Phones used to get the full-size file.
- Photos taken upright on a phone no longer appear on their side in the smaller copies made for phones. The update removes the wrong copies. Click **Create smaller copies** in System & Backup to make them again.
- Two items with the same title saved at the same moment each get their own address. One of them used to end in an error.
- If the first setup was cut off half-way, opening the site again finishes it. If it can't, the page tells you what to do.
- Articles without a photo show the right first letter in every language, such as Chinese or Arabic.
- The sign-in, contact, checkout and other visitor forms refuse very large or oddly made input.
- Tries at the same moment now all count towards the sign-in limit.
- Laravel and other packages are updated, with security fixes for four of them.

**Upgrading**
- This version changes the database. The one-click update does that for you. If you update by hand with the ZIP, click **Run Database Updates** in System & Backup afterwards. Until then the Trash stays hidden and nothing can be deleted from those lists.

**Not tested in this release**
- Every screen on a real phone. Phone layouts were checked in a desktop browser at phone size.
- AI Studio with a real key from an AI provider, and custom SMTP on a real host.
- Sending thousands of photos to Dropbox, and copies close to the size limits.
- The new photo size buttons in Firefox.
- The admin as a Client / Editor on a real host. The automatic tests cover it.

### v1.1.8 — New Version Alerts, Easier Telegram Setup and Safer Saving

**New version alerts**
- When a new version of Mudah CMS is out, Super Admins see a notice on the dashboard with a link to update. If email or Telegram alerts are set up, one message goes out per version, in the site's language. If it can't be sent, the site tries again the next day, up to three times.
- The site asks GitHub about once a day, started by a page visit or a cron job. GitHub sees your server's address, but not your site's name or your details. Nothing updates by itself.
- To turn it off, untick **New versions of Mudah CMS** in **Settings > Notifications**. That stops the daily check, the notice and the messages.

**Easier Telegram setup**
- You no longer have to look up a chat ID. Paste the token from @BotFather in **Settings > Notifications**, click **Connect Telegram** and tap Start in your bot. It works for a group too.
- The connection uses a one-time code, so someone else who messages your bot doesn't get your alerts.
- When something is wrong, the message says what to do, where it used to say "Not Found". A token copied with extra text around it still works.

**Fixes**
- One-click updates from v1.1.4 or v1.1.5 now keep the lines cPanel adds to `.htaccess`, such as your chosen PHP version. If your host's default PHP is older than 8.3, the update can still stop and put the old version back. Then update by hand with the ZIP instead, as the [cPanel guide](docs/CPANEL-INSTALL.md) shows.
- **Page Builder:** text you type while a save is still running, or right after it, is no longer lost.
- **Page Builder:** a page made with **New Page** begins as a draft. Tick **Live** and save when it's ready for visitors. Sample products, photos and links are added when you save it as Live, not when you load the sections.
- **Page Builder:** saving a draft says it's a draft. A page holds up to 50 sections and a section up to 24 items. The builder now stops there and tells you, where it used to drop the extra ones.
- **Page Builder:** after you move a section, the buttons in its panel still act on that section. They could move, copy or delete the wrong one.
- **HTML view in the editor:** a closing tag too many, or a whole pasted page, no longer makes the text after it disappear when you save. HTML comments are removed.
- **Lock Page Section Structure for Client / Editor:** clients can change the text of cards, questions and plans, but can't add or remove any.
- **Footer and social links:** deleting one no longer removes another, and deleted links stay deleted when the form comes back with a warning.
- **Two people editing:** Site Settings, Design & Colors and products now warn you when someone else saved while you had the form open, like pages and posts already did. Two saves at the very same moment are caught too.
- **Pages:** a page made of sections has a link to the Page Builder in its form, in place of a text box that visitors never saw.
- **Restoring an older version** of a page or post also empties the fields that were empty back then, and brings back the hidden header and footer.
- **Shop:** stock held by unpaid orders is freed without a cron job, and one visitor can place at most 10 unpaid orders in two hours.
- **Orders:** an order you reopen gets its full hold time again. If less stock was left when you reopened it, cancelling it gives back only what it took.
- **Order messages:** what a buyer types stays in its own field in your email and Telegram alerts. The receipt no longer repeats the buyer's name.
- **Shop:** a product you marked **Out of Stock** yourself stays that way when an order is cancelled.
- **Orders:** if someone changed an order after you opened the list, your older page no longer undoes it. You see a message instead.
- **Contact form:** messages keep their line breaks and characters like `<`, as in "Budget <RM500".
- When a long form comes back with a mistake in it, the page scrolls to the message.
- Web addresses with odd search or category values no longer show an error page.
- **Pages:** opening the Page Builder twice at the same moment no longer makes two home pages. If you already have a spare one, you can now delete it from the page list. Visitors only ever see the first.
- **Full backup:** files left behind when the host stops a backup half-way are cleared after an hour, and the backup checks for free disk space before it starts.
- **cPanel Auto Mail** also works on hosts that turn off PHP's `proc_open`. It used to fail there, so alerts, login codes and password reset emails never went out.
- **Two people saving at once:** a save now waits its turn for a few seconds. Before, it could stop with "database is locked" and lose what you typed. This covers every save, including settings, pages, products and checkout.
- **Hosts that limit PHP:** full backups, one-click updates, Undo and smaller image copies now work when the host turns off `set_time_limit` or `ignore_user_abort`. If one-click updates fail on your site for this reason, install v1.1.8 from the ZIP once.
- **Setup:** if you leave the contact email blank, it stays blank. Setup used to show your login email to visitors instead. Alerts still go to your login email. To check a site you already have, look at **Contact Email** in Site Settings.
- **SMTP encryption:** choosing **None** is now kept. It used to go back to SSL.
- The sitemap uses much less memory on sites with thousands of articles.
- Changing the site key (`cms:rotate-key`) on a full disk no longer risks damaging `.env`.
- Laravel and other packages are updated to their latest small releases.

**Account safety**
- Adding a Super Admin, changing an account's email, password or role, or switching an account back on under **Users** asks for your own password and sends a security alert.
- If you change the SMTP host, port or encryption, you type the SMTP password again. The saved one is only sent to the server it was saved for.
- Creating an AI access token asks for your password and sends a security alert. Changing your password, or logging out all other devices, cancels your AI access tokens, so connected AI tools need a new one afterwards.
- With **TLS / STARTTLS** chosen, email is only sent when the connection is encrypted. If your mail server doesn't offer that, sending stops, login codes by email included, until you choose **SSL** or **None**. After updating, send a test email to check.
- A change to your payment details, or to the site's contact email, is also reported to the email address used before the change. The same goes for changes to where your alerts are sent, how they're sent or which ones you get.
- Passwords you typed are no longer kept when a form comes back with a mistake.
- **Forgot password** only appears once the site's own address is set in `.env`. Site Settings shows the line to add if it's missing.
- Five wrong password checks inside the admin lock those checks for 15 minutes, and each one is written to the security log.
- You can't turn off email or Telegram while someone still gets their login codes that way. The message names the accounts.
- Sign-in, orders, forms and other actions each have their own limit, so using one no longer blocks another.

**Themes and add-ons**
- An add-on or theme with a badly written `addon.json` or `theme.json` is refused and can't break the site.
- Theme and add-on files are saved one at a time and swapped in only when complete, so a full disk can't leave half a file behind. Edits to add-on code now keep the previous version in **Version History**.
- If a theme's files can't be copied to the public folder, for example on a full disk, visitors still get the page with the old files. A copy that stopped half-way is finished on a later visit.
- The safety check for uploaded themes and add-ons is stricter.
- Theme and add-on CSS can use `scroll-behavior` and `overscroll-behavior`. They used to be refused by mistake.
- Clicking **Replace** twice no longer loses the previous version, and two uploads with the same name can't overwrite each other.
- A template with too many loops inside loops is stopped before it slows the site down.
- In add-on and AI theme templates, a `{{ value }}` can go in text or inside an attribute's quotes, but not in a tag or attribute name. `{{{ raw }}}` values and rich text can't go inside a tag at all. An installed add-on that does either won't load until its template is changed.

**Not tested in this release**
- Every screen on a real iPhone. It had a quick look on one, and phone layouts were checked in a desktop browser at phone size.
- AI Studio with a real key from an AI provider.
- Custom SMTP on a real host. cPanel Auto Mail was tested on one.
- Hosts that turn off `set_time_limit` or `ignore_user_abort`. That was tested on a computer with the functions turned off, not on such a host.
- Very large backups, and cancelling a backup download half-way.

### v1.1.7 — Three New Built-in Themes, a Save Bar and Phone Fixes

**New built-in themes**
Every theme works with every module (blog, shop, gallery, link-in-bio pages) and with the Page Builder. Colours, fonts and the footer change in **Design & Colors**, and each theme has its own colour sets.
- **Editorial**, for community newsletters, associations and news sites: a red margin line, Literata type, and Paper, White and Night colour sets.
- **Storefront**, for small shops, cafes and home sellers: prices on a hang tag, an **Order on WhatsApp** button always in the header, Gabarito type, and Market, Pandan and Night market colour sets. Its front page shows how to order, the latest news and the Contact Form.
- **Showcase**, for photographers, designers and portfolios: a slim side rail with the site name, photos edge to edge with captions like gallery wall labels, Schibsted Grotesk type, and Darkroom, Concrete and White cube colour sets. Its front page shows your Gallery / Portfolio photos.
- The fonts are stored on your own site (SIL Open Font License), so no font is loaded from another site.
- **Built-in themes are read-only**, Starter included. The code editor shows them with a **Duplicate to edit** button, and saving, deleting, ZIP uploads, AI Studio, AI connectors and file-history restores never write into them.

**Upgrading**
- **One-click update:** if your site already had its own theme in a folder named `editorial`, `storefront` or `showcase`, the update keeps it as `editorial-custom` (or `storefront-custom`, `showcase-custom`) with its colours, design, file history and AI token limits, and it stays your active theme. **Undo update** puts everything back.
- **Manual ZIP upgrade:** if you made your own theme in a folder named `editorial`, `storefront` or `showcase`, rename that folder **before** you extract the ZIP, then choose it again in **Theme Studio**. See the [cPanel guide](docs/CPANEL-INSTALL.md).

**Theme check**
- Activating a theme whose blog list, article or page would come out empty for visitors now asks you to confirm first, on the Themes page and in AI Studio. The theme list in Settings won't switch to such a theme and points you to the Themes page.
- AI Studio and AI connectors save such a theme as a draft instead of publishing it, and can't change the live theme in a way that empties one of its pages.
- **AI Studio** can list the models your provider offers today. Click **Show available models** in the provider settings and choose one.
- **AI Studio** asks the AI once more to fix any theme-check problems if the first answer came quickly enough, and keeps the new answer only if it has fewer problems.
- The AI guides for themes and add-ons now say to set a text colour wherever they set a background, so add-ons stay readable on light and dark themes.

**Save bar**
- Design & Colors, Site Settings and the forms for pages, posts, products, users, your profile and add-on settings now show a bar at the bottom of the screen as soon as you change something, with **Save Changes** and **Discard** buttons.
- The browser asks before you leave a page with unsaved changes.

**On phones**
- Buttons and cards you tap no longer stay highlighted, and buttons react as soon as your finger lands, on the site and in the admin.
- The page behind the open cart, photo viewer, admin menu or a dialog stays still while you scroll it.
- Fields in the admin and the Page Builder no longer make iPhones zoom in.
- The Page Builder and the admin menu fit the screen instead of running under the browser's address bar.

**Long text and missing photos** (all four built-in themes)
- Long web addresses, emails and names wrap instead of pushing the page sideways, the footer on phones included.
- Wide tables in pages scroll on their own, and excerpts in lists stop at three lines.
- Post, page and gallery photos whose file was deleted are left out instead of showing as broken. Products show their plain placeholder.
- Long footer text and link labels in other scripts, like Chinese or Arabic, no longer break the footer or wipe its links.
- Starter: a long menu moves to its own row on desktop, and the phone menu opens right under the header.
- Showcase: the side rail shows a soft shadow when its menu runs past the bottom of the screen.

**Fixes**
- Opening the **Visual Page Builder** on a site without a builder home page no longer replaces the live home page. The new home page starts as a draft and goes live when you publish it.
- **Undo update**, and restoring a backup made before an update, now bring your own theme back intact, even when the update added files to its folder.
- An **Undo** your host stops part-way can be finished from the same browser. If a file can't be put back, the database still is, and **System & Backup** offers to try again. A new update waits until that's done.
- When a save fails, for example because the form was open too long, going **Back** keeps what you typed.
- Boxes you untick stay unticked when a form comes back with a mistake in it.
- Saving a product no longer puts back stock that was sold while the form was open, and typing a new quantity puts it back on sale if it sold out in the meantime.
- If a new update fails to download, you can still undo the previous one.
- Double-clicking **Save** no longer sends the form twice.
- **Shop:** clicking the order button twice, or trying again after a lost connection, no longer creates a second order. A buyer whose order was saved no longer sees an error when something small fails afterwards.
- Several visitors ordering, sending forms or signing in at the same moment no longer get an error page.
- **Backups:** a copy that didn't finish, for example on a full disk, is thrown away instead of counting as a backup. **System & Backup** says when the last daily backup failed.
- Restoring the oldest safety copy works. It used to be deleted just before the restore, which then failed.
- If a backup can't be brought up to date while you restore it, your site goes back to how it was, and the message says so.
- Failed backups and failed order, form and password emails are now written to the error log on live sites.
- **Two people editing:** if someone else saved the same page or post while you had it open, you're asked before their version is replaced. This works in the forms and in the Page Builder.
- **Long shops and galleries** in the Page Builder show 60 items at a time with a **Load more** button.
- **Cart:** it stays filled when a buyer reloads or opens another page in the same tab, and ordering still works after the page has been open for hours.
- **Paying:** the cart picks up price changes, and the payment details after an order show the exact total to pay.
- **Page Builder:** if you've been signed out, it tells you to sign in again in a new tab, and keeps your changes on the page.
- **Undo last update** keeps you signed in and tells you it worked. Before, you could land on the sign-in page with no message.
- Site Settings are saved all together. An error half-way no longer saves only some of them.
- Themes and add-ons made with AI or uploaded as a ZIP are only reported as installed when every file was saved. If one can't be, the old files stay.
- Failed sign-ins no longer push other entries out of the security log.
- Old request counts are cleared from the database once a day.
- **Content Width** and **Header Navigation Style** work on Editorial and Storefront, and **Page Alignment** works on Editorial. Showcase keeps its side rail, and the Design page says what it doesn't change.
- A draft made in the Page Builder says so in the bar signed-in users see on the site.
- Editorial: text stays readable on the accent colour in every colour set, buttons stay light on dark sections, and long site names wrap on phones.
- The new themes keep their own fonts unless you pick fonts for them, and a font is no longer downloaded twice.
- Blog topics have an **All** link, featured images get alt text, and the contact text uses the full width when the Contact Form is off.
- The save bar can't send a form twice, and other forms on the same page ask before your changes are lost.
- AI Studio and AI connectors show edits to the live theme as published.
- The Contact Form keeps dark text on its white card when the theme is dark.
- Gallery cards use the theme's font.
- **AI Studio:** the default models for Claude, OpenAI, OpenRouter and Groq were retired or about to be, and are replaced. When a provider no longer has the model you saved, AI Studio switches to our default and tries again, as it already did for Gemini. AI Studio now tells you when it does this. Long answers get more time.
- **AI Studio:** the saved API key is removed when you change the provider or the custom address, so it's never sent to another company. Paste the key for the new one. A custom address also works without `/chat/completions` at the end.
- **Theme preview** stays on when you click links on your site, and its bar is translated.
- **Bio links** can be edited.
- Typing a new quantity for a product that ran out puts it back on sale.
- Loading the blog layout no longer puts your own uncategorised posts into sample categories.
- The Page Builder's phone **Preview** button no longer shows on desktop.
- What was left of the old click-to-edit feature is gone, including its upload and save addresses. Text saved with it still shows, and **System & Backup** links to it when a site has some. Changes to that text are kept in **Version History**.

### v1.1.6 — Full Audit: Security, Updates & Fixes

A release from a full review of the CMS, from install to update. **Every site should upgrade.**

**Security**
- **Themes can't sneak in script.** The Zero-JS check now sees through template comments, entity-encoded and split `javascript:` links, and `frame`/`frameset`/`portal` tags. Theme bundles may only hold `theme.json`, `templates/*.html` and `assets/css/*.css`, and HTML files are never copied into the public theme folder.
- **Shop stock can't be held hostage.** Checkout is limited per visitor (5 a minute, 20 an hour), and unconfirmed, unpaid orders give their stock back after 48 hours (**Settings > Shop > Hold stock for**, 0 turns it off). DuitNow / bank transfer orders still waiting for their payment to be checked get three times as long.
- **Lockouts don't lock you out.** When strangers trip the account lock, a browser that has signed in before can still sign in.
- Links in emails (orders, messages, low stock, status links) always use the saved site address, never the address a visitor's browser sent.
- The admin path can't be set to a blocked folder (`config`, `routes`, ...), the blog address or a page's address.
- Session cookies are marked secure on HTTPS sites automatically. `README`, `CHANGELOG` and license files are no longer served.
- Updated libraries with known security fixes (Guzzle, Symfony).

**One-click updates** (an update runs with the version already installed, so these protect updates *from* v1.1.6 onwards)
- An update interrupted half-way (host timeout, closed tab) now puts back exactly the files it had moved, and the update page says so.
- Your host's own `.htaccess` blocks (PHP version, caching) survive an update.
- The database copy for undoing an update is taken once visitors are paused, so no order or message is lost.
- The site counts as started only when it really answers, not when it redirects to the installer.
- A failed update check (GitHub busy) is retried after 30 minutes instead of 12 hours.
- After **Download full backup**, the update page refreshes itself once the download starts, so the tick box unlocks straight away.
- Backups check for free disk space first, and a backup this site saved can always be restored, whatever its size.
- Restoring a backup also clears SQLite's side files, so the restored data shows straight away.
- Releases are built only when their tests pass and the tag matches the version.

**Fixes**
- **Install:** the installer checks PHP and its extensions first and says what's missing. The Contact Form and WhatsApp button start switched on, as in a demo install.
- **Shop:** the DuitNow / bank transfer tick is honoured (shops already offering it keep it switched on after the update). Deleting a completed or paid order no longer puts its items back in stock. A product with 0 in stock shows as sold out. Each order keeps the currency it was placed in, so changing currency later doesn't relabel old orders. Admin pages warn when visitors can't order because no way to pay is set up.
- **Switched-off modules** (blog, shop, gallery, links) are closed to visitors too, not just hidden from menus. A switched-off shop shows no payment details, and a switched-off blog gives themes no News link.
- **Version history:** restoring a version first saves the current one, so a restore can be undone. Articles keep their category, publish date and address. **Reset design** saves fonts, layout and footer too, not just colours.
- **Time zone:** new setting (default Asia/Kuala_Lumpur). Publish times are entered and shown in it, article dates on the site and dates in the admin follow it, and future articles show as **Scheduled**. Backup and export file names, order numbers, visitor statistics and the times on the update page follow it too.
- **Sites in a subfolder:** links and images typed as `/contact` anywhere (articles, pages, sections, themes, add-ons, bio links, the footer, the announcement bar) now get the site's folder, as do the DuitNow QR, share images and Page Builder previews. To link to something else on the same domain, use its full `https://` address.
- **Blog address change:** old article links redirect to the new address.
- **Page Builder:** empty sections are hidden from visitors (with a hint in the builder), shortcodes work in text and FAQ sections, shop text is translated, and category filters stay on the current page. "Contact" buttons lead to the Contact page or WhatsApp when the page has no form.
- Page addresses can't take the blog or admin address. Gallery items need a usable image. Deleting an image still in use asks first and says where it's used. The media picker loads more and can search (the Page Builder's picker loads more too).
- Wider images are offered at full sharpness on large screens.
- Products' **Active** and **Featured** ticks and users' **Active** tick save correctly. Admin errors are shown next to the form that was sent.
- **White-label:** client sites use their own initial or logo as the tab icon, new sites don't say "Powered by Mudah CMS", and emails never name the CMS.
- **Error pages** show the site's name in its language instead of a plain server page.
- **Emails, admin screens and visitor pages** are fully translated, including form errors, month names, the WhatsApp order message and the built-in add-ons' text (until you change it).
- **Client Structure Lock** also covers the Pages screen: a locked client edits each page's words and pictures, but can't add, delete, re-address or re-order pages or change the menu. The sign-in code is no longer in the email subject.
- Built-in themes and add-ons warn before editing that updates replace changes to them.

**Theme check**
- **Theme check:** Theme Studio now warns when a theme's blog list, article or page template will come out empty for visitors: a homepage-only list such as `other_blog_posts` on the blog page, `slot.content` outside `layout.html`, a page that never shows `posts`, `post.body` or `page.body`, or a `layout.html` missing `{{{ slot.content }}}`, `{{{ slot.head }}}` or `{{{ slot.body_end }}}`. The warnings show for every installed theme on the Themes page, in the code editor, in AI Studio, and in the AI connector's reply. Nothing is blocked.
- **AI Studio guide:** the instructions given to the AI now list the names each page template receives, so AI-made themes use `{{#each posts}}` on the blog page and `{{{ post.body }}}` / `{{{ page.body }}}` on article and page templates.

### v1.1.5 — Safer Theme & Add-on Re-uploads

- **Confirm before replacing:** uploading a ZIP for a theme or add-on that is already installed no longer replaces it straight away. Theme Studio / Add-ons shows the installed and uploaded versions side by side, with a clear warning when the upload is older, and waits for **Replace** or **Cancel**.
- **Previous version kept:** replacing keeps the old version, and a **Restore vX** button puts it back in one click (themes also refresh their public files). Deleting a theme or add-on removes its kept copy.
- Replacements and restores are recorded in the security log.
- **Full backup any time:** System & Backup now always offers **Download full backup**, and says whether this hosting is ready for one-click updates (or why not), even when no update is out yet.
- **Fix: `/public` in addresses on sites in a subfolder.** An address ending in `/` (like `example.com/web/admin/`) could redirect to `.../web/public/admin` on some hosts, and the logo then failed to load there. The redirect now happens before the site is routed into `/public`, and images saved at either address load at both.
- **Fix: Undo after a one-click update** now also clears the cached page templates, so the admin never shows text codes from the version that was undone.
- **Fix: image previews in the admin** (pages, posts, products, gallery, logo, DuitNow QR) now load on sites in a subfolder.

### v1.1.4 — One-Click Updates

- **One-click updates:** System & Backup now shows when a new version is out (it checks GitHub twice a day) and can install it with one click. Before the Update button unlocks, you must download a **full backup**: the database, uploaded files, your themes and add-ons, and `.env`.
- **Safe by design:** the upgrade ZIP is installed only when its signature matches the release build. It is unpacked into a side folder first, visitors see an "Updating" page for about a minute, and the site checks the new version starts. If anything fails, the old files and database are put back automatically.
- **Undo last update:** goes back to the previous version, files and database, until the next update.
- If one-click is not possible on a host (no PHP zip extension, folders not writable, or the site cannot reach itself), the page says why and links the manual upgrade steps, which still work as before.
- The first update to v1.1.4 is done by hand (upload the upgrade ZIP); every update after that can be one click.

### v1.1.3 — Security, Reliability & Owner Tools

A large security and bug-fix release, plus tools for accounts, the shop, search engines and backups. **Every site should upgrade.** Before you upgrade, read [Upgrading to v1.1.3](docs/CPANEL-INSTALL.md#upgrading-to-v113-read-first): a few things now behave differently.

#### Security fixes
- **Templates:** fixed a stored cross-site scripting (XSS) hole where post, page or builder content could be run as template code. Templates can now read only public site settings.
- **Themes & add-ons:** theme and add-on names and file paths are checked everywhere, so they can no longer reach files outside their own folder.
- **Theme & add-on ZIPs:** banned files (such as `.php`) are refused from the ZIP's file list, before anything is unpacked, so they never touch the server's disk and can't set off the host's malware scanner. The Studio editor now also refuses names like `shell.php.css`.
- **Uploads & links:**
  - Uploaded images are named after their real file type.
  - The uploads folder serves images only.
  - Links (builder, footer, bio links) refuse tricks such as `//other-site.com` and `java script:`. Bio links can no longer be used to send visitors to other sites.
- **Installs & releases:**
  - Each site now gets its own security key. Run `php artisan cms:rotate-key` on older sites when the Dashboard asks.
  - Demo accounts are never created on live sites.
  - `/install` stays locked once the site is set up.
  - Release ZIPs never contain a real `.env` or database.
- **Sign-in & 2FA:**
  - Failed sign-ins are limited per account as well as per IP.
  - 2FA codes work only once and expire after 10 minutes.
  - Recovery codes can't be used twice.
  - Changing your password signs out your other devices.
  - Changing 2FA or your email asks for your password.
  - Passwords need 8+ characters with letters and numbers.
- **Editor limits:**
  - The Client Structure Lock is now also enforced when restoring old versions.
  - Only Super Admins can switch modules on or add sample data.
  - Changes to bank or DuitNow payment details are logged, and a security alert is sent.
- **Backups:** downloading the database backup asks for your password and is logged.
- **Password reset & devices:**
  - Reset emails link to your site address (`APP_URL` in `.env`), never to an address taken from the visitor's request.
  - A password reset also lifts the sign-in lock on that account.
  - Signing out one device also ends its "remember me" cookie, and a restore ends all of them.
- **Restore:** a backup made with a different security key (before `cms:rotate-key`, or on another site) is refused, because it would lock 2FA users out. `cms:rotate-key` saves a fresh backup straight away. The database swap never leaves a half-written file.
- **AI Studio & AI API:**
  - Token permissions are checked on every action, and "Allow publishing" is off unless you tick it.
  - New tokens expire (30 days, 90 days, 1 year or never).
  - AI-made themes and add-ons contain no JavaScript and have size limits.
  - AI add-on overwrites keep a restorable version.
  - API keys no longer appear in error messages.
  - The MCP endpoint follows JSON-RPC 2.0.
- **Add-on sandbox:**
  - Add-on output now goes through a strict HTML filter.
  - Disguised `javascript:` links, redirects, forms that send data to other sites and stylesheets loaded from other sites are removed.
  - Disguised CSS and SVG tricks are caught.
- **Content Security Policy:** every page now tells the browser to run only this site's own scripts, so a script injected into content can't run.
- **Upgrade ZIP:** now also updates `public/uploads/.htaccess`, so upgraded sites get the images-only uploads rule. Your uploaded files are not touched.

#### Shop & forms
- Fixed a crash when changing an order's status in the admin.
- **Stock counts:**
  - A placed order reduces the stock count, and two buyers can't both get the last item.
  - Cancelling an order puts the items back.
  - Deleting an open order puts the items back. Reopening a cancelled order takes them again and marks low stock.
  - Orders placed before v1.1.3 never change stock counts.
  - Buyers checking out at the same moment no longer see an error.
  - Products without a stock count stay unlimited.
- **After checkout:** the cart now shows the bank / DuitNow details and a **Send my order on WhatsApp** button. Before, nothing opened.
- **WhatsApp checkout** is offered only when a WhatsApp number is set.
- **Cart and prices:**
  - The same product added twice becomes one order line.
  - Prices accept at most 2 decimals.
  - The spam trap now works.
- **Contact form:**
  - Number fields accept large values and decimals; before, values over 255 were refused.
  - Two fields with the same label no longer overwrite each other.
- **Order status page for buyers:** after checkout the buyer gets a private link showing their items, total, order and payment status and, while unpaid, how to pay. It never shows their name, phone or address, and stops working after 90 days.
- **Email receipts:** when site email is on, the cart asks for an optional email and sends the buyer a receipt with that link.
- **Low-stock alerts:** set "Low stock at" in Site Settings > E-Commerce & Checkout (default 3). A product that drops to that count is marked Low Stock and you get one alert.
- **Export CSV** for Orders and the Form Inbox (Excel-safe; every export is logged).

#### New
- **Accounts:**
  - A Super Admin can reset another user's 2FA from Users > Edit (for a lost phone). It needs your password and signs that user out everywhere.
  - My Account lists your signed-in devices, and you can sign out any one of them.
- **AI tokens** can be limited to chosen theme slugs.
- **Backups & restore (System & Backup):** "Save backup now", an optional daily automatic backup (no cron needed, last 7 kept), and restore from a saved backup or an uploaded `.sqlite` file. A safety copy is always saved before a restore.
- **Forgot password?** Password reset by email, shown when site email is on. A reset never skips 2FA. Without email: `php artisan cms:reset-password you@example.com`.
- **SEO:**
  - `/sitemap.xml` lists the home page, published pages and blog posts.
  - `/robots.txt` points search engines to it.
  - Pages carry a canonical link plus Open Graph / Twitter share tags, so links shared on WhatsApp, Facebook and X show a title, description and image.
  - Published posts carry Article data for Google.
- **Form message clean-up (PDPA):** in Site Settings > Admin Security, a Super Admin can delete Form Inbox messages older than 6, 12 or 24 months. The default is Never, and orders are never deleted.
- **Cloudflare / proxy support:** set `TRUSTED_PROXIES=cloudflare` in `.env` so login limits see each visitor's real IP.

#### Speed & housekeeping
- **Faster pages:** themes and add-ons are security-scanned once per page load instead of up to 21 times, and the home page loads only what it shows.
- **No waiting on alerts:** email and Telegram alerts are sent after the page responds, so visitors never wait on them.
- **Smaller images on phones:** uploads get WebP copies (480, 960 and 1600 px) that browsers pick automatically. System & Backup has a button to create them for older images.
- **Accessibility:**
  - Uploads no longer use the file name as alt text. The Media Library marks images without alt text, and pages use the alt text you write there.
  - The cart and gallery viewer keep keyboard focus inside, close with Escape and return focus when closed.
- **GitHub workflows** run with read-only access by default.
- **Fixes found before release:**
  - Emails are saved in lowercase, so accounts saved with capital letters can sign in and reset their password.
  - Sites in a subfolder get correct share images, image sizes and alt text.
  - Very large images are skipped for smaller copies when the server is short of memory, instead of failing.
  - Theme and add-on names from ZIPs, AI Studio and the AI API always come out valid, so the theme can be opened and deleted again. The AI API keeps underscores in names, and a token limited to some themes lists only those.
  - AI Studio can refine the built-in theme again.

---

<a id="bahasa-melayu"></a>
## Bahasa Melayu

### v1.1.9 — Sandaran di Luar Hosting dan Tong Sampah

**Salinan di luar hosting**
- Laman anda boleh menghantar salinan berkunci datanya ke chat Telegram, Dropbox anda sendiri, atau kedua-duanya, setiap hari. Hidupkannya di **Sistem & Sandaran > Salinan di Luar Hosting**.
- Salinan itu mengandungi halaman, artikel, pesanan, mesej, tetapan, tema dan add-on. Dropbox turut menerima gambar anda dan menyimpan 30 salinan terakhir. Telegram tidak menerima gambar, dan bot Telegram tidak boleh menghantar fail melebihi 50 MB.
- **Simpan kod pemulihan di luar laman web anda.** Hanya kod itu yang boleh membuka salinan. Jika anda kehilangan laman dan kod itu, tiada sesiapa boleh membukanya.
- Untuk memulihkan laman, pasang Mudah CMS dan gunakan **Pulihkan Sandaran** dengan fail `.locked` dan kodnya, atau sambungkan Dropbox yang sama dan klik **Pulihkan daripada Dropbox**, yang boleh mengembalikan gambar juga.
- Jika laman anda berpindah ke alamat lain, salinan berhenti seketika sehingga anda menghidupkannya semula di sana. Papan pemuka akan memberitahu anda. Dengan cara ini, laman ujian tidak menghantar datanya menggantikan salinan laman sebenar.
- Jika anda menggunakan satu Dropbox untuk beberapa laman, setiap laman mendapat foldernya sendiri. Sesiapa yang boleh mengurus Dropbox di salah satu laman itu juga boleh melihat salinan laman yang lain.
- Sandaran harian yang disimpan di hosting kini turut berjalan selepas lawatan biasa, jadi di kebanyakan hosting ia tidak perlu lagi menunggu seseorang membuka admin.

**Tong Sampah**
- Halaman, artikel dan produk yang dipadam disimpan dalam **Tong Sampah** selama 30 hari. Item yang dikembalikan masih tersembunyi, jadi anda yang memilih bila pelawat boleh melihatnya semula.
- Hanya Super Admin boleh memadam sesuatu selama-lamanya sebelum 30 hari itu tamat.
- Gambar tidak masuk ke Tong Sampah, dan item yang dipadam sebelum versi ini tidak boleh dikembalikan.

**Lebih mudah digunakan**
- **Gambar dalam teks:** klik gambar dalam editor untuk menjadikannya kecil, sederhana atau lebar penuh, dan untuk meletakkannya di kiri, tengah atau kanan. Boleh digunakan dalam artikel, halaman dan Pembina Halaman.
- **Produk:** jika pelawat belum boleh melihat produk anda di mana-mana halaman, skrin Produk akan memberitahu anda dan menyenaraikan langkahnya. Selepas itu, ia memaparkan pautan ke halaman tersebut.
- **Pustaka Media:** tandakan beberapa gambar, atau semua di halaman itu, dan padamkannya sekali gus. Jika ada yang masih digunakan, anda akan nampak di mana sebelum apa-apa dipadam.
- **Berita:** bahagian artikel kini bernama **Berita**, bukan lagi "Berita & Blog". Jika anda memilih nama sendiri, nama itu kekal.
- **Panduan CMS:** bab dibuka satu demi satu, dan carian membuka bab yang sepadan. Super Admin turut mendapat pautan ke wiki.
- Tetapan Laman, Sistem & Sandaran, Reka Bentuk & Warna dan Studio AI kini ada sebaris butang di atas untuk terus ke setiap bahagian halaman.

**Pembaikan**
- Gambar di dalam artikel dan halaman kini memuatkan salinan yang lebih kecil jika itu sudah memadai. Dahulu telefon menerima fail saiz penuh.
- Gambar yang diambil secara menegak dengan telefon tidak lagi terbaring dalam salinan kecil untuk telefon. Kemas kini ini membuang salinan yang salah. Klik **Cipta salinan lebih kecil** di Sistem & Sandaran untuk membuatnya semula.
- Dua item dengan tajuk yang sama yang disimpan pada saat yang sama kini mendapat alamat masing-masing. Dahulu salah satunya berakhir dengan ralat.
- Jika persediaan pertama terhenti separuh jalan, buka semula laman untuk menyiapkannya. Jika tidak dapat disiapkan, halaman itu memberitahu apa yang perlu dibuat.
- Artikel tanpa gambar menunjukkan huruf pertama yang betul dalam semua bahasa, seperti Cina atau Arab.
- Borang log masuk, borang hubungi, checkout dan borang pelawat yang lain menolak input yang terlalu besar atau pelik.
- Cubaan log masuk pada saat yang sama kini semuanya dikira dalam had log masuk.
- Laravel dan pakej lain dikemas kini, termasuk pembaikan keselamatan untuk empat daripadanya.

**Naik taraf**
- Versi ini mengubah pangkalan data. Kemas kini satu klik melakukannya untuk anda. Jika anda mengemas kini secara manual dengan ZIP, klik **Jalankan Kemas Kini Pangkalan Data** di Sistem & Sandaran selepas itu. Sebelum itu, Tong Sampah tidak kelihatan dan tiada item boleh dipadam daripada senarai tersebut.

**Belum diuji dalam keluaran ini**
- Setiap skrin pada telefon sebenar. Susun atur telefon disemak dalam pelayar komputer pada saiz telefon.
- Studio AI dengan kunci sebenar daripada penyedia AI, dan SMTP sendiri di hos sebenar.
- Menghantar beribu-ribu gambar ke Dropbox, dan salinan yang hampir dengan had saiz.
- Butang saiz gambar yang baharu dalam Firefox.
- Panel admin sebagai Klien / Editor di hos sebenar. Ujian automatik meliputinya.

### v1.1.8 — Makluman Versi Baharu, Telegram Lebih Mudah dan Simpanan Lebih Selamat

**Makluman versi baharu**
- Apabila versi baharu Mudah CMS dikeluarkan, Super Admin akan nampak notis pada papan pemuka dengan pautan untuk mengemas kini. Jika makluman emel atau Telegram sudah ditetapkan, satu mesej dihantar bagi setiap versi, dalam bahasa laman. Jika mesej gagal dihantar, laman cuba lagi pada hari berikutnya, sehingga tiga kali.
- Laman bertanya kepada GitHub kira-kira sekali sehari, dimulakan oleh lawatan ke laman atau cron job. GitHub nampak alamat pelayan anda, tetapi bukan nama laman atau butiran anda. Tiada apa-apa dikemas kini dengan sendirinya.
- Untuk mematikannya, buang tanda pada **Versi baharu Mudah CMS** di **Tetapan > Notifikasi**. Semakan harian, notis dan mesej akan berhenti.

**Penyediaan Telegram yang lebih mudah**
- Anda tidak perlu lagi mencari Chat ID. Tampal token daripada @BotFather di **Tetapan > Notifikasi**, klik **Sambung Telegram** dan tekan Start dalam bot anda. Cara ini juga boleh digunakan untuk group.
- Sambungan ini menggunakan kod sekali guna, jadi orang lain yang menghantar mesej kepada bot anda tidak akan menerima notifikasi anda.
- Jika ada masalah, mesej akan memberitahu apa yang perlu dibuat. Dahulu ia hanya menyebut "Not Found". Token yang disalin bersama teks lain juga masih boleh digunakan.

**Pembaikan**
- Kemas kini satu klik daripada v1.1.4 atau v1.1.5 kini mengekalkan baris yang cPanel tambah dalam `.htaccess`, seperti versi PHP pilihan anda. Jika PHP asal hosting anda lebih lama daripada 8.3, kemas kini masih boleh terhenti dan versi lama dipulihkan. Kalau begitu, kemas kini secara manual dengan ZIP seperti dalam [panduan cPanel](docs/CPANEL-INSTALL.md).
- **Pembina Halaman:** teks yang anda taip semasa simpanan sedang berjalan, atau sejurus selepasnya, tidak lagi hilang.
- **Pembina Halaman:** halaman yang dibuat dengan **Halaman Baru** bermula sebagai draf. Tandakan **Aktif** dan simpan apabila sudah siap untuk pelawat. Produk, gambar dan pautan contoh ditambah apabila anda menyimpannya sebagai Aktif, bukan semasa bahagian itu dimuatkan.
- **Pembina Halaman:** mesej simpanan kini menyatakan jika halaman itu masih draf. Satu halaman memuatkan hingga 50 bahagian dan satu bahagian hingga 24 item. Pembina kini berhenti di situ dan memberitahu anda, sedangkan dahulu lebihannya dibuang.
- **Pembina Halaman:** selepas anda mengalihkan bahagian, butang dalam panelnya tetap bertindak pada bahagian itu. Dahulu butang itu boleh mengalih, menyalin atau memadam bahagian yang salah.
- **Paparan HTML dalam editor:** tag penutup yang berlebihan, atau seluruh halaman yang ditampal, tidak lagi menyebabkan teks selepasnya hilang apabila disimpan. Komen HTML dibuang.
- **Kunci Struktur Seksyen untuk Klien / Editor:** klien boleh menukar teks kad, soalan dan pelan, tetapi tidak boleh menambah atau membuangnya.
- **Pautan footer dan media sosial:** memadam satu pautan tidak lagi membuang pautan lain, dan pautan yang dipadam kekal terpadam apabila borang dipaparkan semula dengan amaran.
- **Dua orang menyunting:** Tetapan Laman, Reka Bentuk & Warna dan produk kini memberi amaran jika orang lain menyimpan semasa borang anda terbuka, seperti halaman dan artikel sebelum ini. Dua simpanan pada saat yang sama juga dikesan.
- **Halaman:** halaman yang dibina daripada bahagian kini ada pautan ke Pembina Halaman dalam borangnya, menggantikan kotak teks yang tidak pernah dilihat pelawat.
- **Memulihkan versi lama** halaman atau artikel turut mengosongkan medan yang kosong ketika itu, dan memulihkan tetapan sembunyi header dan footer.
- **Kedai:** stok yang ditahan oleh pesanan belum bayar dilepaskan tanpa cron job, dan seorang pelawat boleh membuat paling banyak 10 pesanan belum bayar dalam masa dua jam.
- **Pesanan:** pesanan yang anda buka semula mendapat tempoh tahanan penuh sekali lagi. Jika stok yang tinggal kurang semasa dibuka semula, pembatalan hanya memulangkan jumlah yang diambil.
- **Mesej pesanan:** apa yang pembeli taip kekal dalam medannya sendiri dalam makluman emel dan Telegram anda. Resit tidak lagi mengulang nama pembeli.
- **Kedai:** produk yang anda tandakan **Habis Stok** sendiri kekal begitu apabila pesanan dibatalkan.
- **Pesanan:** jika orang lain mengubah pesanan selepas anda membuka senarai, halaman lama anda tidak lagi membatalkan perubahan itu. Anda akan nampak mesej.
- **Borang hubungi:** mesej mengekalkan baris baharu dan aksara seperti `<`, contohnya "Bajet <RM500".
- Apabila borang panjang dipaparkan semula kerana ada kesilapan, halaman terus menatal ke mesejnya.
- Alamat web dengan nilai carian atau kategori yang pelik tidak lagi memaparkan halaman ralat.
- **Halaman:** membuka Pembina Halaman dua kali pada saat yang sama tidak lagi menghasilkan dua laman utama. Jika anda sudah ada yang lebih, anda kini boleh memadamnya daripada senarai halaman. Pelawat hanya nampak yang pertama.
- **Sandaran penuh:** fail yang tertinggal apabila hosting menghentikan sandaran separuh jalan dibuang selepas sejam, dan ruang cakera disemak sebelum sandaran bermula.
- **cPanel Auto Mail** kini berfungsi juga pada hos yang menutup `proc_open` PHP. Sebelum ini ia gagal di situ, jadi makluman, kod log masuk dan emel tetapan semula kata laluan tidak pernah dihantar.
- **Dua orang menyimpan serentak:** simpanan kini menunggu giliran selama beberapa saat. Sebelum ini ia boleh terhenti dengan mesej "database is locked" dan apa yang anda taip hilang. Ini meliputi semua simpanan, termasuk tetapan, halaman, produk dan checkout.
- **Hos yang mengehadkan PHP:** sandaran penuh, kemas kini satu klik, Undo dan salinan imej kecil kini berfungsi walaupun hos menutup `set_time_limit` atau `ignore_user_abort`. Jika kemas kini satu klik gagal di laman anda atas sebab ini, pasang v1.1.8 daripada ZIP sekali.
- **Persediaan:** jika e-mel perhubungan dibiarkan kosong, ia kekal kosong. Sebelum ini e-mel log masuk anda dipaparkan kepada pelawat. Makluman masih dihantar ke e-mel log masuk anda. Untuk laman sedia ada, semak **E-mel Perhubungan** dalam Tetapan Laman.
- **Penyulitan SMTP:** pilihan **Tiada** kini kekal. Dahulu ia kembali kepada SSL.
- Peta laman (sitemap) menggunakan jauh lebih sedikit memori pada laman yang ada beribu-ribu artikel.
- Menukar kunci laman (`cms:rotate-key`) semasa cakera penuh tidak lagi berisiko merosakkan `.env`.
- Laravel dan pakej lain dikemas kini kepada keluaran kecil terkini.

**Keselamatan akaun**
- Menambah Super Admin, menukar e-mel, kata laluan atau peranan sesuatu akaun, atau mengaktifkannya semula di **Pengguna** memerlukan kata laluan anda sendiri dan menghantar makluman keselamatan.
- Jika anda menukar hos, port atau penyulitan SMTP, anda perlu menaip semula kata laluan SMTP. Kata laluan yang disimpan hanya dihantar kepada pelayan asalnya.
- Menjana token akses AI memerlukan kata laluan anda dan menghantar makluman keselamatan. Menukar kata laluan, atau log keluar semua peranti lain, membatalkan token akses AI anda, jadi alat AI yang disambungkan perlukan token baharu selepas itu.
- Jika **TLS / STARTTLS** dipilih, e-mel hanya dihantar apabila sambungan disulitkan. Jika pelayan mel anda tidak menawarkannya, penghantaran berhenti, termasuk kod log masuk melalui e-mel, sehingga anda memilih **SSL** atau **Tiada**. Selepas kemas kini, hantar e-mel ujian untuk menyemak.
- Perubahan pada butiran bayaran, atau pada emel hubungan laman, turut dimaklumkan kepada alamat emel yang digunakan sebelum perubahan itu. Begitu juga dengan perubahan pada tempat dan cara makluman anda dihantar, atau makluman yang anda terima.
- Kata laluan yang anda taip tidak lagi disimpan apabila borang dipaparkan semula kerana ada kesilapan.
- **Lupa kata laluan** hanya muncul selepas alamat laman ditetapkan dalam `.env`. Tetapan Laman menunjukkan baris yang perlu ditambah jika tiada.
- Lima semakan kata laluan yang salah dalam admin menyekat semakan itu selama 15 minit, dan setiap satu direkodkan dalam log keselamatan.
- Anda tidak boleh mematikan emel atau Telegram selagi ada orang yang menerima kod log masuk melaluinya. Mesej itu menamakan akaun berkenaan.
- Log masuk, pesanan, borang dan tindakan lain kini ada had masing-masing, jadi menggunakan satu tidak menyekat yang lain.

**Tema dan add-on**
- Add-on atau tema dengan `addon.json` atau `theme.json` yang salah tulis akan ditolak dan tidak boleh merosakkan laman.
- Fail tema dan add-on disimpan satu demi satu dan hanya ditukar apabila lengkap, jadi cakera penuh tidak meninggalkan fail separuh siap. Suntingan kod add-on kini menyimpan versi sebelumnya dalam **Sejarah Versi**.
- Jika fail tema tidak dapat disalin ke folder awam, contohnya kerana cakera penuh, pelawat masih mendapat halaman dengan fail lama. Salinan yang terhenti separuh jalan disiapkan pada lawatan kemudian.
- Semakan keselamatan untuk tema dan add-on yang dimuat naik lebih ketat.
- CSS tema dan add-on boleh menggunakan `scroll-behavior` dan `overscroll-behavior`. Dahulu kedua-duanya ditolak secara silap.
- Menekan **Ganti** dua kali tidak lagi menghilangkan versi sebelumnya, dan dua muat naik dengan nama yang sama tidak boleh menimpa satu sama lain.
- Templat dengan terlalu banyak gelung di dalam gelung dihentikan sebelum memperlahankan laman.
- Dalam templat add-on dan tema AI, `{{ nilai }}` boleh diletakkan dalam teks atau di dalam tanda petikan atribut, tetapi bukan pada nama tag atau nama atribut. Nilai `{{{ mentah }}}` dan teks kaya tidak boleh diletakkan di dalam tag langsung. Add-on yang sudah dipasang dan berbuat salah satu daripadanya tidak akan dimuatkan sehingga templatnya diubah.

**Belum diuji dalam keluaran ini**
- Setiap skrin pada iPhone sebenar. Ia dilihat sepintas lalu pada sebuah iPhone, dan susun atur telefon disemak dalam pelayar komputer pada saiz telefon.
- Studio AI dengan kunci sebenar daripada penyedia AI.
- SMTP sendiri di hos sebenar. cPanel Auto Mail sudah diuji di hos sebenar.
- Hos yang menutup `set_time_limit` atau `ignore_user_abort`. Ini diuji di komputer dengan fungsi itu ditutup, bukan di hos sedemikian.
- Sandaran yang sangat besar, dan muat turun sandaran yang dibatalkan separuh jalan.

### v1.1.7 — Tiga Tema Terbina Baharu, Bar Simpan dan Pembaikan Telefon

**Tema terbina baharu**
Setiap tema berfungsi dengan semua modul (blog, kedai, galeri, halaman link-in-bio) dan dengan Pembina Halaman. Warna, fon dan footer ditukar dalam **Reka Bentuk & Warna**, dan setiap tema mempunyai set warnanya sendiri.
- **Editorial**, untuk buletin komuniti, persatuan dan laman berita: garis margin merah, huruf Literata, dan set warna Paper, White dan Night.
- **Storefront**, untuk kedai kecil, kafe dan penjual dari rumah: harga pada tag gantung, butang **Tempah di WhatsApp** sentiasa di header, huruf Gabarito, dan set warna Market, Pandan dan Night market. Halaman utamanya menunjukkan cara menempah, berita terkini dan Borang Hubungi.
- **Showcase**, untuk jurugambar, pereka dan portfolio: rel sisi nipis dengan nama laman, gambar dari tepi ke tepi dengan kapsyen seperti label dinding galeri, huruf Schibsted Grotesk, dan set warna Darkroom, Concrete dan White cube. Halaman utamanya menunjukkan gambar Galeri / Portfolio anda.
- Fon disimpan dalam laman anda sendiri (SIL Open Font License), jadi tiada fon dimuatkan dari laman lain.
- **Tema terbina hanya boleh dibaca**, termasuk Starter. Editor kod menunjukkannya dengan butang **Salin untuk disunting**, dan simpan, padam, muat naik ZIP, Studio AI, penyambung AI dan pemulihan sejarah fail tidak pernah menulis ke dalamnya.

**Naik taraf**
- **Kemas kini satu klik:** jika laman anda sudah mempunyai tema sendiri dalam folder bernama `editorial`, `storefront` atau `showcase`, kemas kini menyimpannya sebagai `editorial-custom` (atau `storefront-custom`, `showcase-custom`) bersama warna, reka bentuk, sejarah fail dan had token AI, dan ia kekal sebagai tema aktif anda. **Batalkan kemas kini** memulihkan semuanya.
- **Naik taraf ZIP manual:** jika anda membuat tema sendiri dalam folder bernama `editorial`, `storefront` atau `showcase`, namakan semula folder itu **sebelum** anda mengekstrak ZIP, kemudian pilihnya semula dalam **Studio Tema**. Lihat [panduan cPanel](docs/CPANEL-INSTALL.md).

**Semakan tema**
- Mengaktifkan tema yang senarai blog, artikel atau halamannya akan kosong kepada pelawat kini meminta pengesahan dahulu, di halaman Tema dan dalam Studio AI. Senarai tema dalam Tetapan tidak akan bertukar kepada tema sebegitu dan menunjukkan anda ke halaman Tema.
- Studio AI dan penyambung AI menyimpan tema sebegitu sebagai draf dan tidak menerbitkannya, dan tidak boleh mengubah tema aktif sehingga salah satu halamannya kosong.
- **Studio AI** boleh menyenaraikan model yang ditawarkan penyedia anda sekarang. Klik **Tunjuk model yang ada** dalam tetapan penyedia dan pilih satu.
- **Studio AI** meminta AI membaiki masalah semakan tema sekali lagi jika jawapan pertama cukup cepat, dan hanya menyimpan jawapan baharu jika masalahnya lebih sedikit.
- Panduan AI untuk tema dan add-on kini meminta warna teks ditetapkan di mana-mana latar belakang ditetapkan, supaya add-on kekal mudah dibaca pada tema cerah dan gelap.

**Bar simpan**
- Reka Bentuk & Warna, Tetapan Laman dan borang untuk halaman, pos, produk, pengguna, profil anda dan tetapan add-on kini memaparkan bar di bawah skrin sebaik sahaja anda mengubah sesuatu, dengan butang **Simpan Perubahan** dan **Buang**.
- Pelayar bertanya dahulu sebelum anda meninggalkan halaman yang ada perubahan belum disimpan.

**Di telefon**
- Butang dan kad yang anda ketik tidak lagi kekal berwarna, dan butang bertindak balas sebaik sahaja jari anda menyentuhnya, di laman dan di panel admin.
- Halaman di belakang troli, paparan gambar, menu admin atau dialog yang terbuka kekal diam semasa anda menatalnya.
- Ruangan dalam panel admin dan Pembina Halaman tidak lagi membuat iPhone mengezum masuk.
- Pembina Halaman dan menu admin muat dalam skrin, tidak lagi terlindung di bawah bar alamat pelayar.

**Teks panjang dan gambar hilang** (keempat-empat tema terbina)
- Alamat web, emel dan nama yang panjang turun ke baris baharu dan tidak lagi menolak halaman ke tepi, termasuk footer di telefon.
- Jadual lebar dalam halaman boleh ditatal sendiri, dan petikan dalam senarai berhenti pada tiga baris.
- Gambar pos, halaman dan galeri yang failnya telah dipadam tidak dipaparkan, bukan lagi gambar rosak. Produk menunjukkan gambar ganti biasa.
- Teks footer dan label pautan yang panjang dalam tulisan lain, seperti Cina atau Arab, tidak lagi merosakkan footer atau memadam pautannya.
- Starter: menu yang panjang turun ke barisnya sendiri di desktop, dan menu telefon dibuka tepat di bawah header.
- Showcase: rel sisi menunjukkan bayang lembut apabila menunya melepasi bawah skrin.

**Pembaikan**
- Membuka **Pembina Halaman Visual** pada laman tanpa halaman utama pembina tidak lagi menggantikan halaman utama yang aktif. Halaman utama baharu bermula sebagai draf dan hanya aktif apabila anda menerbitkannya.
- **Batalkan kemas kini**, dan memulihkan sandaran yang dibuat sebelum kemas kini, kini mengembalikan tema anda sendiri dengan lengkap, walaupun kemas kini menambah fail ke dalam foldernya.
- **Batalkan kemas kini** yang dihentikan separuh jalan oleh pihak hosting boleh disambung daripada pelayar yang sama. Jika ada fail yang tidak dapat dipulihkan, pangkalan data tetap dipulihkan, dan **Sistem & Sandaran** memberi pilihan untuk cuba lagi. Kemas kini baharu perlu menunggu sehingga itu selesai.
- Apabila simpan gagal, contohnya kerana borang dibuka terlalu lama, menekan **Kembali** mengekalkan apa yang anda taip.
- Kotak yang anda nyahtanda kekal tidak bertanda apabila borang dipaparkan semula kerana ada kesilapan.
- Menyimpan produk tidak lagi mengembalikan stok yang terjual semasa borang dibuka, dan menaip kuantiti baharu menjadikannya boleh dibeli semula jika ia habis dijual pada masa itu.
- Jika kemas kini baharu gagal dimuat turun, anda masih boleh membatalkan kemas kini sebelumnya.
- Menekan **Simpan** dua kali tidak lagi menghantar borang dua kali.
- **Kedai:** menekan butang pesanan dua kali, atau mencuba semula selepas sambungan terputus, tidak lagi menghasilkan pesanan kedua. Pembeli yang pesanannya sudah disimpan tidak lagi melihat ralat apabila perkara kecil selepas itu gagal.
- Beberapa pelawat yang memesan, menghantar borang atau log masuk pada saat yang sama tidak lagi mendapat halaman ralat.
- **Sandaran:** salinan yang tidak siap, contohnya kerana cakera penuh, dibuang dan tidak lagi dikira sebagai sandaran. **Sistem & Sandaran** memaklumkan bila sandaran harian terakhir gagal.
- Salinan keselamatan yang paling lama kini boleh dipulihkan. Sebelum ini ia dipadam sejurus sebelum pemulihan, lalu pemulihan gagal.
- Jika sandaran tidak dapat dikemas kini semasa anda memulihkannya, laman anda kembali seperti asal dan mesejnya menyatakan demikian.
- Sandaran yang gagal serta e-mel pesanan, borang dan kata laluan yang gagal kini ditulis ke log ralat pada laman sebenar.
- **Dua orang menyunting:** jika orang lain menyimpan halaman atau artikel yang sama semasa anda membukanya, anda ditanya dahulu sebelum versi mereka diganti. Ini berfungsi dalam borang dan Pembina Halaman.
- **Kedai dan galeri yang panjang** dalam Pembina Halaman memaparkan 60 item setiap kali dengan butang **Muat lagi**.
- **Troli:** kekal berisi apabila pembeli memuat semula atau membuka halaman lain dalam tab yang sama, dan pesanan masih boleh dibuat selepas halaman dibuka berjam-jam.
- **Bayaran:** troli mengikut perubahan harga, dan butiran bayaran selepas pesanan menunjukkan jumlah tepat yang perlu dibayar.
- **Pembina Halaman:** jika anda telah dilog keluar, anda diminta log masuk semula dalam tab baharu, dan perubahan anda kekal pada halaman itu.
- **Batalkan kemas kini terakhir** mengekalkan anda dalam keadaan log masuk dan memberitahu ia berjaya. Sebelum ini, anda boleh terus ke halaman log masuk tanpa sebarang mesej.
- Tetapan Laman disimpan sekali gus. Ralat di pertengahan tidak lagi menyimpan sebahagian sahaja.
- Tema dan add-on yang dibuat dengan AI atau dimuat naik sebagai ZIP hanya dilaporkan sebagai dipasang apabila semua fail telah disimpan. Jika ada yang gagal, fail lama dikekalkan.
- Log masuk yang gagal tidak lagi menolak keluar entri lain daripada log keselamatan.
- Kiraan permintaan lama dibersihkan daripada pangkalan data sekali sehari.
- **Lebar Kandungan** dan **Gaya Navigasi Header** berfungsi pada Editorial dan Storefront, dan **Jajaran Halaman** berfungsi pada Editorial. Showcase mengekalkan rel sisinya, dan halaman Reka Bentuk menyatakan apa yang tidak diubahnya.
- Draf yang dibuat dalam Pembina Halaman ditandakan pada bar yang dilihat pengguna yang log masuk di laman.
- Editorial: teks kekal mudah dibaca pada warna aksen dalam setiap set warna, butang kekal cerah pada bahagian gelap, dan nama laman yang panjang turun ke baris baharu di telefon.
- Tema baharu mengekalkan fonnya sendiri melainkan anda memilih fon untuknya, dan fon tidak lagi dimuat turun dua kali.
- Topik blog mempunyai pautan **Semua**, gambar utama mempunyai teks alt, dan teks hubungan menggunakan lebar penuh apabila Borang Hubungi dimatikan.
- Bar simpan tidak menghantar borang dua kali, dan borang lain pada halaman yang sama bertanya dahulu sebelum perubahan anda hilang.
- Studio AI dan penyambung AI menunjukkan suntingan pada tema aktif sebagai sudah diterbitkan.
- Borang Hubungi mengekalkan teks gelap pada kad putihnya apabila tema gelap.
- Kad galeri menggunakan fon tema.
- **Studio AI:** model lalai untuk Claude, OpenAI, OpenRouter dan Groq sudah atau hampir ditamatkan, dan telah diganti. Apabila penyedia tidak lagi mempunyai model yang anda simpan, Studio AI bertukar kepada model lalai kami dan mencuba semula, seperti yang sudah dilakukan untuk Gemini. Studio AI kini memberitahu anda apabila ini berlaku. Jawapan panjang diberi lebih masa.
- **Studio AI:** API key yang disimpan dibuang apabila anda menukar penyedia atau alamat tersuai, jadi ia tidak dihantar kepada syarikat lain. Tampal key untuk penyedia baharu. Alamat tersuai juga berfungsi tanpa `/chat/completions` di hujungnya.
- **Pratonton tema** kekal apabila anda klik pautan di laman anda, dan barnya sudah diterjemah.
- **Pautan bio** boleh disunting.
- Menaip bilangan baharu untuk produk yang sudah habis membolehkannya ditempah semula.
- Memuatkan susunan blog tidak lagi memasukkan artikel anda yang tiada kategori ke dalam kategori contoh.
- Butang **Pratonton** untuk telefon dalam Pembina Halaman tidak lagi muncul di desktop.
- Baki ciri klik-untuk-sunting lama sudah dibuang, termasuk alamat muat naik dan simpannya. Teks yang disimpan dengannya masih dipaparkan, dan **Sistem & Sandaran** memberi pautan kepadanya jika laman ada teks itu. Perubahan pada teks itu disimpan dalam **Sejarah Versi**.

### v1.1.6 — Audit Penuh: Keselamatan, Kemas Kini & Pembaikan

Keluaran hasil semakan penuh CMS, dari pemasangan hingga kemas kini. **Setiap laman patut naik taraf.**

**Keselamatan**
- **Tema tidak boleh menyeludup skrip.** Semakan Zero-JS kini mengesan komen templat, pautan `javascript:` yang dikodkan atau dipecahkan, dan tag `frame`/`frameset`/`portal`. Bundle tema hanya boleh mengandungi `theme.json`, `templates/*.html` dan `assets/css/*.css`, dan fail HTML tidak pernah disalin ke folder tema awam.
- **Stok kedai tidak boleh ditahan.** Checkout dihadkan bagi setiap pelawat (5 seminit, 20 sejam), dan pesanan yang belum disahkan dan belum dibayar memulangkan stok selepas 48 jam (**Tetapan > Kedai > Tahan stok selama**, 0 mematikannya). Pesanan DuitNow / pindahan bank yang bayarannya masih menunggu semakan diberi tiga kali lebih lama.
- **Sekatan tidak mengunci anda.** Apabila orang asing mencetuskan sekatan akaun, pelayar yang pernah log masuk masih boleh log masuk.
- Pautan dalam e-mel (pesanan, mesej, stok rendah, pautan status) sentiasa menggunakan alamat laman yang disimpan, bukan alamat yang dihantar pelayar pelawat.
- Laluan admin tidak boleh ditetapkan kepada folder yang disekat (`config`, `routes`, ...), alamat blog atau alamat halaman.
- Kuki sesi ditanda selamat secara automatik pada laman HTTPS. Fail `README`, `CHANGELOG` dan lesen tidak lagi dihidangkan.
- Pustaka dengan pembaikan keselamatan diketahui dikemas kini (Guzzle, Symfony).

**Kemas kini satu klik** (kemas kini dijalankan oleh versi yang sedang dipasang, jadi perlindungan ini berkuat kuasa untuk kemas kini *dari* v1.1.6 dan seterusnya)
- Kemas kini yang terhenti separuh jalan (had masa hos, tab ditutup) kini memulangkan tepat fail yang telah dipindahkan, dan halaman kemas kini memberitahunya.
- Blok `.htaccess` hos anda sendiri (versi PHP, cache) kekal selepas kemas kini.
- Salinan pangkalan data untuk membatalkan kemas kini diambil selepas pelawat dijeda, jadi tiada pesanan atau mesej yang hilang.
- Laman dikira telah bermula hanya apabila ia benar-benar menjawab, bukan apabila ia dialihkan ke pemasang.
- Semakan kemas kini yang gagal (GitHub sibuk) dicuba semula selepas 30 minit, bukan 12 jam.
- Selepas **Muat turun sandaran penuh**, halaman kemas kini dimuat semula sendiri sebaik sahaja muat turun bermula, jadi kotak tanda terbuka serta-merta.
- Sandaran menyemak ruang cakera dahulu, dan sandaran yang disimpan oleh laman ini sentiasa boleh dipulihkan, walau apa pun saiznya.
- Memulihkan sandaran turut membersihkan fail sampingan SQLite, jadi data yang dipulihkan terus dipaparkan.
- Keluaran hanya dibina apabila ujiannya lulus dan tag sepadan dengan versi.

**Pembaikan**
- **Pemasangan:** pemasang menyemak PHP dan sambungannya dahulu dan memberitahu apa yang tiada. Borang Hubungi dan butang WhatsApp dihidupkan sejak awal, seperti pemasangan demo.
- **Kedai:** tanda DuitNow / pindahan bank dipatuhi (kedai yang sudah menawarkannya kekal dihidupkan selepas kemas kini). Memadam pesanan yang selesai atau sudah dibayar tidak lagi memulangkan item ke stok. Produk dengan stok 0 dipaparkan habis dijual. Setiap pesanan menyimpan mata wang semasa ia dibuat, jadi menukar mata wang kemudian tidak menukar label pesanan lama. Halaman admin memberi amaran apabila pelawat tidak boleh membuat pesanan kerana tiada cara bayaran disediakan.
- **Modul yang dimatikan** (blog, kedai, galeri, pautan) turut ditutup kepada pelawat, bukan sekadar disembunyikan dari menu. Kedai yang dimatikan tidak memaparkan butiran pembayaran, dan blog yang dimatikan tidak memberi tema pautan Berita.
- **Sejarah versi:** memulihkan versi menyimpan versi semasa dahulu, jadi pemulihan boleh dibatalkan. Artikel menyimpan kategori, tarikh terbit dan alamatnya. **Tetapkan semula reka bentuk** turut menyimpan fon, susun atur dan footer, bukan hanya warna.
- **Zon waktu:** tetapan baharu (lalai Asia/Kuala_Lumpur). Masa terbitan dimasukkan dan dipaparkan dalam zon ini, tarikh artikel di laman dan tarikh dalam admin mengikutnya, dan artikel akan datang ditanda **Dijadualkan**. Nama fail sandaran dan eksport, nombor pesanan, statistik pelawat dan masa di halaman kemas kini juga mengikutnya.
- **Laman dalam subfolder:** pautan dan gambar yang ditaip sebagai `/contact` di mana-mana (artikel, halaman, seksyen, tema, add-on, pautan bio, footer, bar pengumuman) kini diberi folder laman, begitu juga QR DuitNow, gambar perkongsian dan pratonton Page Builder. Untuk memaut ke sesuatu yang lain di domain yang sama, gunakan alamat penuh `https://`.
- **Tukar alamat blog:** pautan artikel lama dialihkan ke alamat baharu.
- **Page Builder:** seksyen kosong disembunyikan daripada pelawat (dengan petunjuk dalam builder), kod pendek berfungsi dalam seksyen teks dan FAQ, teks kedai diterjemah, dan penapis kategori kekal di halaman semasa. Butang "Hubungi" membawa ke halaman Hubungi atau WhatsApp apabila halaman itu tiada borang.
- Alamat halaman tidak boleh mengambil alamat blog atau admin. Item galeri memerlukan imej yang boleh digunakan. Memadam imej yang masih digunakan bertanya dahulu dan memberitahu di mana ia digunakan. Pemilih media boleh memuatkan lagi dan mencari (pemilih dalam Page Builder juga boleh memuatkan lagi).
- Imej yang lebih lebar ditawarkan dengan ketajaman penuh pada skrin besar.
- Tanda **Aktif** dan **Pilihan** produk serta tanda **Aktif** pengguna disimpan dengan betul. Ralat admin dipaparkan di sebelah borang yang dihantar.
- **White-label:** laman pelanggan menggunakan huruf awal atau logo sendiri sebagai ikon tab, laman baharu tidak menyebut "Powered by Mudah CMS", dan e-mel tidak pernah menamakan CMS.
- **Halaman ralat** memaparkan nama laman dalam bahasanya, bukan halaman pelayan biasa.
- **E-mel, skrin admin dan halaman pelawat** diterjemah sepenuhnya, termasuk ralat borang, nama bulan, mesej pesanan WhatsApp dan teks add-on terbina dalam (selagi anda tidak mengubahnya).
- **Kunci Struktur Klien** turut meliputi skrin Halaman: klien yang dikunci boleh menyunting perkataan dan gambar setiap halaman, tetapi tidak boleh menambah, memadam, menukar alamat atau menyusun semula halaman, atau mengubah menu. Kod log masuk tidak lagi dalam subjek e-mel.
- Tema dan add-on terbina dalam memberi amaran sebelum disunting bahawa kemas kini menggantikan perubahan padanya.

**Semakan tema**
- **Semakan tema:** Theme Studio kini memberi amaran apabila templat senarai blog, artikel atau halaman sesuatu tema akan kosong bagi pelawat: senarai khas halaman utama seperti `other_blog_posts` di halaman blog, `slot.content` di luar `layout.html`, halaman yang tidak pernah memaparkan `posts`, `post.body` atau `page.body`, atau `layout.html` tanpa `{{{ slot.content }}}`, `{{{ slot.head }}}` atau `{{{ slot.body_end }}}`. Amaran dipaparkan untuk setiap tema yang dipasang di halaman Tema, dalam penyunting kod, dalam AI Studio, dan dalam jawapan penyambung AI. Tiada apa yang disekat.
- **Panduan AI Studio:** arahan kepada AI kini menyenaraikan nama yang diterima oleh setiap templat halaman, supaya tema buatan AI menggunakan `{{#each posts}}` di halaman blog dan `{{{ post.body }}}` / `{{{ page.body }}}` pada templat artikel dan halaman.

### v1.1.5 — Muat Naik Semula Tema & Add-on Lebih Selamat

- **Sahkan sebelum menggantikan:** memuat naik ZIP bagi tema atau add-on yang sudah dipasang tidak lagi menggantikannya serta-merta. Studio Tema / Add-on menunjukkan versi yang dipasang dan yang dimuat naik, dengan amaran jelas jika muat naik itu versi lebih lama, dan menunggu **Ganti** atau **Batal**.
- **Versi sebelumnya disimpan:** penggantian menyimpan versi lama, dan butang **Pulihkan vX** mengembalikannya dengan satu klik (tema turut menyegarkan fail awamnya). Memadam tema atau add-on turut membuang salinan simpanannya.
- Penggantian dan pemulihan direkodkan dalam log keselamatan.
- **Sandaran penuh pada bila-bila masa:** Sistem & Sandaran kini sentiasa menawarkan **Muat turun sandaran penuh**, dan memberitahu sama ada hosting ini sedia untuk kemas kini satu klik (atau sebabnya), walaupun belum ada kemas kini.
- **Pembaikan: `/public` dalam alamat bagi laman dalam subfolder.** Alamat yang berakhir dengan `/` (seperti `contoh.com/web/admin/`) boleh dialihkan ke `.../web/public/admin` pada sesetengah hos, dan logo gagal dimuatkan di situ. Pengalihan kini berlaku sebelum laman dihalakan ke `/public`, dan imej yang disimpan di mana-mana alamat dimuatkan di kedua-duanya.
- **Pembaikan: Batal selepas kemas kini satu klik** kini turut mengosongkan templat halaman yang disimpan, supaya admin tidak memaparkan kod teks daripada versi yang dibatalkan.
- **Pembaikan: pratonton imej dalam admin** (halaman, artikel, produk, galeri, logo, QR DuitNow) kini dimuatkan pada laman dalam subfolder.

### v1.1.4 — Kemas Kini Satu Klik

- **Kemas kini satu klik:** Sistem & Sandaran kini memaklumkan apabila versi baharu keluar (semakan ke GitHub dua kali sehari) dan boleh memasangnya dengan satu klik. Sebelum butang Kemas Kini dibuka, anda perlu memuat turun **sandaran penuh**: pangkalan data, fail yang dimuat naik, tema dan add-on anda, serta `.env`.
- **Selamat dari awal:** ZIP naik taraf hanya dipasang jika tandatangannya sepadan dengan binaan keluaran. Ia dibuka ke folder sampingan dahulu, pelawat melihat halaman "Sedang dikemas kini" selama kira-kira seminit, dan laman menyemak versi baharu bermula. Jika ada yang gagal, fail lama dan pangkalan data dipulihkan secara automatik.
- **Batalkan kemas kini terakhir:** kembali ke versi sebelumnya, fail dan pangkalan data, sehingga kemas kini seterusnya.
- Jika kemas kini satu klik tidak boleh dibuat di sesebuah hosting (tiada sambungan PHP zip, folder tidak boleh ditulis, atau laman tidak dapat menghubungi dirinya), halaman menerangkan sebabnya dan memautkan langkah naik taraf manual, yang masih berfungsi seperti biasa.
- Kemas kini pertama ke v1.1.4 dibuat secara manual (muat naik ZIP naik taraf); selepas itu, setiap kemas kini boleh dibuat dengan satu klik.

### v1.1.3 — Keselamatan, Kebolehpercayaan & Alat Pemilik

Keluaran besar untuk keselamatan dan pembaikan pepijat, serta alat untuk akaun, kedai, enjin carian dan sandaran. **Semua laman patut naik taraf.** Sebelum naik taraf, baca [Naik Taraf ke v1.1.3](docs/CPANEL-INSTALL.md#naik-taraf-ke-v113-baca-dahulu): beberapa perkara kini berfungsi secara berbeza.

#### Pembaikan keselamatan
- **Templat:** menutup lubang XSS tersimpan di mana kandungan artikel, halaman atau pembina boleh dijalankan sebagai kod templat. Templat kini hanya boleh membaca tetapan awam laman.
- **Tema & add-on:** nama dan laluan fail tema serta add-on disemak di semua tempat, jadi tidak lagi boleh mencapai fail di luar folder sendiri.
- **ZIP tema & add-on:** fail terlarang (seperti `.php`) ditolak daripada senarai fail ZIP, sebelum apa-apa diekstrak, jadi ia tidak pernah menyentuh cakera pelayan dan tidak mencetuskan pengimbas malware hosting. Editor Studio kini juga menolak nama seperti `shell.php.css`.
- **Muat naik & pautan:**
  - Gambar yang dimuat naik dinamakan mengikut jenis fail sebenar.
  - Folder uploads hanya menghidangkan gambar.
  - Pautan (pembina, footer, pautan bio) menolak helah seperti `//laman-lain.com` dan `java script:`. Pautan bio tidak lagi boleh digunakan untuk menghantar pelawat ke laman lain.
- **Pemasangan & keluaran:**
  - Setiap laman kini mempunyai kunci keselamatan sendiri. Jalankan `php artisan cms:rotate-key` pada laman lama apabila Papan Pemuka meminta.
  - Akaun demo tidak pernah dicipta pada laman langsung.
  - `/install` kekal dikunci selepas laman disediakan.
  - ZIP keluaran tidak pernah mengandungi `.env` atau pangkalan data sebenar.
- **Log masuk & 2FA:**
  - Cubaan log masuk gagal dihadkan bagi setiap akaun, bukan hanya setiap IP.
  - Kod 2FA hanya berfungsi sekali dan tamat tempoh selepas 10 minit.
  - Kod pemulihan tidak boleh digunakan dua kali.
  - Menukar kata laluan akan melog keluar peranti lain.
  - Menukar 2FA atau e-mel memerlukan kata laluan.
  - Kata laluan perlu 8+ aksara dengan huruf dan nombor.
- **Had Editor:**
  - Kunci Struktur Klien kini turut dikuatkuasakan semasa memulihkan versi lama.
  - Hanya Super Admin boleh menghidupkan modul atau menambah data contoh.
  - Perubahan butiran bayaran bank atau DuitNow direkodkan, dan amaran keselamatan dihantar.
- **Sandaran:** memuat turun sandaran pangkalan data meminta kata laluan dan direkodkan.
- **Set semula kata laluan & peranti:**
  - E-mel set semula memaut ke alamat laman anda (`APP_URL` dalam `.env`), tidak pernah ke alamat yang diambil daripada permintaan pelawat.
  - Set semula kata laluan turut membuka kunci log masuk akaun itu.
  - Log keluar satu peranti turut menamatkan kuki "ingat saya"nya, dan pemulihan sandaran menamatkan semuanya.
- **Pemulihan:** sandaran yang dibuat dengan kunci keselamatan berbeza (sebelum `cms:rotate-key`, atau di laman lain) ditolak kerana ia akan mengunci keluar pengguna 2FA. `cms:rotate-key` terus menyimpan sandaran baharu. Pertukaran pangkalan data tidak pernah meninggalkan fail separuh ditulis.
- **Studio AI & API AI:**
  - Kebenaran token disemak bagi setiap tindakan, dan "Benarkan penerbitan" dimatikan kecuali anda tandakan.
  - Token baharu mempunyai tempoh tamat (30 hari, 90 hari, 1 tahun atau tiada).
  - Tema dan add-on buatan AI tidak mengandungi JavaScript dan mempunyai had saiz.
  - Add-on yang ditimpa oleh AI menyimpan versi yang boleh dipulihkan.
  - Kunci API tidak lagi muncul dalam mesej ralat.
  - Endpoint MCP mematuhi JSON-RPC 2.0.
- **Sandbox add-on:**
  - Output add-on kini melalui penapis HTML yang ketat.
  - Pautan `javascript:` tersamar, ubah hala, borang yang menghantar data ke laman lain dan stylesheet dari laman lain dibuang.
  - Helah CSS dan SVG tersamar dikesan.
- **Content Security Policy:** setiap halaman kini memberitahu pelayar supaya hanya menjalankan skrip laman ini sendiri, jadi skrip yang diselitkan ke dalam kandungan tidak boleh berjalan.
- **ZIP naik taraf:** kini turut mengemas kini `public/uploads/.htaccess`, jadi laman yang dinaik taraf mendapat peraturan folder muat naik (imej sahaja). Fail yang anda muat naik tidak disentuh.

#### Kedai & borang
- Membaiki ralat semasa menukar status pesanan di admin.
- **Kiraan stok:**
  - Pesanan yang dibuat mengurangkan kiraan stok, dan dua pembeli tidak boleh sama-sama mendapat item terakhir.
  - Membatalkan pesanan mengembalikan item ke stok.
  - Memadam pesanan yang masih dibuka mengembalikan item ke stok. Membuka semula pesanan yang dibatalkan mengambilnya semula dan menandakan stok rendah.
  - Pesanan yang dibuat sebelum v1.1.3 tidak pernah mengubah kiraan stok.
  - Pembeli yang membuat pembayaran pada saat yang sama tidak lagi melihat ralat.
  - Produk tanpa kiraan stok kekal tanpa had.
- **Selepas checkout:** bakul kini memaparkan butiran bank / DuitNow dan butang **Hantar pesanan saya melalui WhatsApp**. Sebelum ini, tiada apa-apa yang dibuka.
- **Checkout WhatsApp** hanya ditawarkan apabila nombor WhatsApp telah ditetapkan.
- **Bakul dan harga:**
  - Produk yang sama ditambah dua kali menjadi satu baris pesanan.
  - Harga menerima paling banyak 2 titik perpuluhan.
  - Perangkap spam kini berfungsi.
- **Borang hubungi:**
  - Medan nombor menerima nilai besar dan perpuluhan; sebelum ini, nilai melebihi 255 ditolak.
  - Dua medan dengan label yang sama tidak lagi menimpa satu sama lain.
- **Halaman status pesanan untuk pembeli:** selepas checkout, pembeli mendapat pautan peribadi yang menunjukkan item, jumlah, status pesanan dan bayaran, serta cara membayar selagi belum dibayar. Ia tidak pernah memaparkan nama, telefon atau alamat mereka, dan tamat selepas 90 hari.
- **Resit e-mel:** apabila e-mel laman dihidupkan, bakul meminta e-mel (pilihan) dan menghantar resit kepada pembeli bersama pautan tersebut.
- **Amaran stok rendah:** tetapkan "Stok rendah pada" di Tetapan Laman > E-Commerce & Checkout (lalai 3). Produk yang jatuh ke jumlah itu ditanda Stok Rendah dan anda menerima satu amaran.
- **Eksport CSV** untuk Pesanan dan Peti Borang (selamat untuk Excel; setiap eksport direkodkan).

#### Baharu
- **Akaun:**
  - Super Admin boleh menetapkan semula 2FA pengguna lain di Pengguna > Sunting (untuk telefon hilang). Ia memerlukan kata laluan anda dan melog keluar pengguna itu daripada semua peranti.
  - Akaun Saya menyenaraikan peranti yang sedang log masuk, dan anda boleh log keluar mana-mana satu.
- **Token AI** boleh dihadkan kepada slug tema yang dipilih.
- **Sandaran & pemulihan (Sistem & Sandaran):** "Simpan sandaran sekarang", sandaran automatik harian (pilihan, tanpa cron, 7 terakhir disimpan), dan pemulihan daripada sandaran tersimpan atau fail `.sqlite` yang dimuat naik. Salinan keselamatan sentiasa disimpan sebelum pemulihan.
- **Lupa kata laluan?** Tetapan semula kata laluan melalui e-mel, dipaparkan apabila e-mel laman dihidupkan. Tetapan semula tidak pernah melangkau 2FA. Tanpa e-mel: `php artisan cms:reset-password anda@contoh.com`.
- **SEO:**
  - `/sitemap.xml` menyenaraikan halaman utama, halaman yang diterbitkan dan artikel blog.
  - `/robots.txt` menunjukkan enjin carian kepadanya.
  - Halaman membawa pautan kanonik serta tag perkongsian Open Graph / Twitter, jadi pautan yang dikongsi di WhatsApp, Facebook dan X memaparkan tajuk, penerangan dan gambar.
  - Artikel yang diterbitkan membawa data Article untuk Google.
- **Pembersihan mesej borang (PDPA):** di Tetapan Laman > Keselamatan Admin, Super Admin boleh memadam mesej Peti Borang yang lebih lama daripada 6, 12 atau 24 bulan. Lalainya Jangan padam, dan pesanan tidak pernah dipadam.
- **Sokongan Cloudflare / proksi:** tetapkan `TRUSTED_PROXIES=cloudflare` dalam `.env` supaya had log masuk melihat IP sebenar setiap pelawat.

#### Kelajuan & penyelenggaraan
- **Halaman lebih pantas:** tema dan add-on diimbas keselamatan sekali bagi setiap muatan halaman, bukan sehingga 21 kali, dan halaman utama hanya memuatkan apa yang dipaparkan.
- **Tiada menunggu amaran:** amaran e-mel dan Telegram dihantar selepas halaman menjawab, jadi pelawat tidak perlu menunggu.
- **Gambar lebih kecil di telefon:** muat naik mendapat salinan WebP (480, 960 dan 1600 px) yang dipilih oleh pelayar secara automatik. Sistem & Sandaran mempunyai butang untuk menciptanya bagi gambar lama.
- **Kebolehcapaian:**
  - Muat naik tidak lagi menggunakan nama fail sebagai teks alt. Pustaka Media menanda gambar tanpa teks alt, dan halaman menggunakan teks alt yang anda tulis di situ.
  - Bakul dan paparan galeri mengekalkan fokus papan kekunci di dalamnya, ditutup dengan Escape dan memulangkan fokus apabila ditutup.
- **Aliran kerja GitHub** berjalan dengan akses baca sahaja secara lalai.
- **Pembaikan yang ditemui sebelum keluaran:**
  - E-mel disimpan dalam huruf kecil, jadi akaun yang disimpan dengan huruf besar boleh log masuk dan set semula kata laluan.
  - Laman dalam subfolder mendapat imej kongsi, saiz imej dan teks alt yang betul.
  - Imej yang sangat besar dilangkau untuk salinan lebih kecil apabila memori pelayan tidak mencukupi, bukannya gagal.
  - Nama tema dan add-on daripada ZIP, AI Studio dan API AI sentiasa sah, jadi tema boleh dibuka dan dipadam semula. API AI mengekalkan garis bawah dalam nama, dan token yang dihadkan kepada tema tertentu hanya menyenaraikan tema itu.
  - AI Studio boleh memperhalusi tema terbina dalam semula.
