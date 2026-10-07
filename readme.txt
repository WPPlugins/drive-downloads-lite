=== Drive Downloads Lite ===
Contributors: drivedownloads
Donate link: https://drivedownloadspro.com/
Tags: google drive woocommerce, google drive downloads, cloud download links, external file downloads, woocommerce digital products
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WooCommerce products to Google Drive with the official Picker and add existing Drive files or folders as product downloads.

== Description ==

Drive Downloads Lite connects WooCommerce with Google Drive so you can turn your Drive files and folders into product downloads in just a few clicks.

Instead of copying and pasting long sharing URLs, you get a clear **“Choose from Google Drive”** button inside the WooCommerce product editor. You pick a folder or file with the official Google picker and the plugin automatically fills the WooCommerce **“File URL”** field for you.

= Google Drive API Setup Video =

Follow this step-by-step video to create and configure the Google Drive API credentials required by Drive Downloads Lite:

https://www.youtube.com/watch?v=Jmpbb_EQMkY

The Lite version is designed to be **simple, safe and fast**:

* Uses your **own** Google Cloud project and OAuth credentials.
* Uses Google's limited **`drive.file`** OAuth scope for new connections, so the app only receives per-file access through Google Picker instead of read-only access to the entire Drive.
* Works with folders/files that you already share (for example “Anyone with the link can view”).
* Does **not** change sharing permissions or file contents in Google Drive.
* Does **not** grant or revoke access per order – it only helps you link existing Drive content to products.

You stay in full control of your Drive. The plugin simply saves time and reduces mistakes when turning those Drive links into WooCommerce downloads.

**Main benefits**

* **Faster product setup** – visually pick Drive items instead of copying and pasting URLs.
* **Fewer broken links** – URLs come directly from the Google Drive picker.
* **Clean admin UI** that matches the Pro edition, so upgrading later is seamless.
* **Lightweight** – no extra database tables, no front-end scripts; everything runs in the WooCommerce admin.

**Typical use cases**

* Simple digital products (PDFs, ZIPs, templates, audio, video, etc.).
* Shared resource libraries where all customers access the same Drive folder.
* Stores that already manage visibility in Google Drive and only need a better way to connect files to WooCommerce products.

= Lite vs Pro =

Drive Downloads Lite focuses on selecting existing Google Drive files or folders and inserting their current shared URLs into WooCommerce. You continue to manage sharing in Google Drive.

Drive Downloads Pro adds **three delivery methods** plus order-aware automation, so you can choose how each product is delivered instead of relying on one shared-link workflow.

**What you get in Lite (this plugin)**

* Connect WooCommerce to Google Drive using your own Google Cloud project and OAuth credentials.
* Open the official Google Picker directly from the WooCommerce product editor.
* Select a Google Drive file or folder and insert its existing shared URL into the WooCommerce download field.
* Set an optional default download name globally or per product.
* Preserve Google Drive `resourceKey` values when Google provides them.
* Allow administrators to use Picker by default and optionally allow trusted Shop Managers.
* Keep Google Drive sharing under your control. Lite does not create, change or revoke customer permissions.

**What you get in Drive Downloads Pro (paid upgrade)**

* **Direct Download** – customers download through WooCommerce without being sent to a Google Drive link. Individual files are streamed through the store and folders can be delivered as temporary ZIP files.
* **Open in Google Drive — Customer only** – grant private Google Drive access to the buyer's Google account.
* **Open in Google Drive — Anyone with the link** – create or reuse a public Reader permission when shared-link delivery is appropriate.
* Choose delivery and access defaults globally and override them per product.
* Automatically apply the configured delivery/access workflow when WooCommerce orders are completed.
* Revoke **private** Drive access on configured events such as cancellation, refund, failed/deleted orders or WooCommerce download expiry, while avoiding incorrect revocation when another valid order still requires access.
* WooCommerce Subscriptions support for Google Drive sharing access; Direct Download continues to follow WooCommerce download permissions.
* Let customers provide a different Google account email at checkout, with optional Gmail-only rules.
* Reader, Commenter or Writer roles plus supported download/copy and re-sharing restrictions.
* Remove an existing public-link permission before granting private access when configured.
* Connect and manage multiple Google Drive accounts and select multiple Drive items in one Picker session.
* Background processing with automatic retries, an operations dashboard and manual retry/resync controls.
* Detailed activity logs and WooCommerce order notes.
* Encrypted credential/token storage and additional Google Drive permission safeguards.
* Priority support, updates and ongoing Pro features.

Start with Lite to validate the Google Drive Picker workflow, then upgrade to Pro when you need Direct Download, private customer access, public-link delivery or automated order-based access management:

[Drive Downloads Pro](https://drivedownloadspro.com/)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install it from “Plugins → Add New”.
2. Activate the plugin through “Plugins → Installed Plugins”.
3. Go to the new **Drive Lite** settings page in the WordPress admin.
4. In your Google Cloud Console:
   * Enable **Google Drive API** and **Google Picker API**.
   * Create an OAuth 2.0 Client (type “Web application”).
   * In **Google Auth Platform → Data Access**, add **`https://www.googleapis.com/auth/drive.file`**. Lite does not need the restricted `drive.readonly` scope for new connections.
   * Add the plugin’s redirect URL shown on the settings page.
   * Copy the numeric **Project number** from Google Cloud; Drive Lite uses it as the Google Picker **App ID**.
   * Create an API key for Google Picker. Restrict it to **Google Picker API** and **Google Drive API**.
   * Under HTTP referrers, allow your WordPress site and **`https://docs.google.com/*`** because Google Picker runs inside a Google-hosted iframe.
5. Copy and paste into the plugin settings and save:
   * Client ID
   * Project number (App ID)
   * Client Secret
   * Picker API key
6. Click **Connect with Google** and complete the OAuth flow. New connections request the limited **`drive.file`** scope recommended for Google Picker workflows.
   * If an existing installation was connected by an older Lite release, Drive Lite keeps that authorization working and shows a one-click reconnect notice so you can migrate to `drive.file` when convenient.
   * After reconnecting successfully with `drive.file`, you can remove the old `drive.readonly` scope from the Google Auth Platform configuration if it is no longer used by another application.
   * If your Google Auth Platform app is External and left in **Testing**, Google can expire test authorizations and require reconnection; use the appropriate publishing status for a long-running store connection.
7. Edit a WooCommerce product and enable “Downloadable”.
8. Go to the **Drive Lite** tab and use the **Choose from Google Drive** button to select a folder or file.
9. Publish or update the product. WooCommerce now uses that Google Drive URL as the download.

== Frequently Asked Questions ==

= Does this plugin make my Google Drive content private per customer? =

No. The Lite version only helps you select Google Drive folders/files and insert their URLs into WooCommerce downloads. It **does not** manage individual user permissions or per-order access.

If you need Direct Download through WooCommerce, private customer access, public-link delivery managed by the plugin, or automatic order-based grant/revocation, use the Pro version: [Drive Downloads Pro](https://drivedownloadspro.com/)

= Are the links public or private? =

The plugin does not force any sharing mode by itself. It uses the share URL returned by Google Drive and you remain in control of how each folder or file is shared.

For a simple “Lite” setup, you typically configure your Drive items as “Anyone with the link can view” and then use those URLs as WooCommerce downloads.

= Does the plugin upload or host my files? =

No. Files stay in your Google Drive account. The plugin only works with URLs and the Google Drive API.

= What data does the plugin store? =

The plugin stores in your WordPress database:

* Google OAuth tokens (access / refresh tokens).
* Your Google Client ID / Client Secret / Picker API key / Google Cloud Project number (App ID).
* The optional Shop Manager Picker-access setting.
* The selected Google Drive URLs linked to each product.

Access tokens and the Client Secret are stored as WordPress options using authenticated encryption through libsodium or OpenSSL. New OAuth connections fail safely when secure encryption is unavailable, and supported legacy values are migrated when possible. No file contents are copied into your WordPress site.


= What happens when I upgrade from Lite to Pro? =

Pro can migrate compatible Lite credentials and product settings. Pro supports Direct Download, private customer access and managed public-link delivery, so it needs capabilities that Lite does not use. After upgrading, connect Google once from Pro so the Pro workflow receives the required Google authorization.

= Is this plugin GDPR compliant? =

The plugin itself does not create new customer fields. It uses the existing WooCommerce order and customer data and works with Google Drive through their API.

As with any site that processes personal data, you should:

* Review Google’s privacy terms.
* Document the use of Google Drive in your privacy policy.
* Ensure you have an appropriate legal basis for processing data.

= Can I use it without WooCommerce? =

No. This plugin is built specifically for WooCommerce downloadable products and requires WooCommerce to be active.

= Does it work on multisite? =

The plugin is designed to work on standard single-site and basic multisite setups. Each site manages its own Google connection and settings.

== External services ==

This plugin connects your WooCommerce store with **Google Drive** using your own app in **Google Cloud Console**.

You will need to:

* Create a Google Cloud project.
* Create OAuth 2.0 credentials (Client ID and Client Secret).
* Create an API key for the Google Picker.
* Copy the numeric Google Cloud Project number used as the Picker App ID.

These are configured on the plugin settings page, following the documentation provided here:

[Documentation](https://drivedownloadspro.com/documentation/)

Through your own Google app, the plugin:

* Lets you sign in with your Google account (OAuth) to link your Drive. New connections use the limited `https://www.googleapis.com/auth/drive.file` scope recommended for Picker-based file selection.
* Shows the Google Drive picker so you can choose folders or files.
* Reads basic information about your Drive user (name, email address and profile photo link).
* Receives the selected Drive item metadata returned by Google Picker (IDs, names, URLs, MIME types and resource keys when present) so it can insert the correct URL into the WooCommerce download field and show the connection status in the admin.

The plugin does **not** upload your files to other servers and does **not** send data to any third party other than Google’s APIs used for this purpose.  
The Lite version does **not** change your Google Drive sharing settings or file contents; it only reads the information needed to build download URLs and display the connection in your dashboard.

Please review Google’s own terms and privacy information here:

* [Google APIs Terms of Service](https://developers.google.com/terms)  
* [Google Privacy Policy](https://policies.google.com/privacy)

== Screenshots ==

1. Drive Lite settings screen with Google connection and Pro upgrade banner.
2. Drive Lite tab in the WooCommerce product editor.
3. Google Drive picker window to select a folder or file.
4. WooCommerce downloads table with a Drive URL inserted as the file URL.

== Changelog ==
= 2.2.8 =
* Updated the public WordPress.org description to match the current Drive Downloads Pro delivery model.
* Documented Pro Direct Download, private customer access and managed public-link delivery accurately.
* Clarified which revocation rules apply to private Drive access and how Direct Download follows WooCommerce permissions.
* Updated the in-plugin Pro upgrade message and synchronized bundled translations.

= 2.2.7 =
* Updated new Google OAuth connections to the least-privilege `drive.file` scope recommended for Google Picker workflows; existing connections remain active until voluntarily reconnected.
* Added Google Cloud Project number (App ID) support and passes it to Google Picker with `setAppId()`.
* Updated API-key guidance for current Google Picker requirements, including `https://docs.google.com/*` and restricting the key to Google Picker API plus Google Drive API.
* Preserves Google Picker `resourceKey` values in generated file and folder links.
* Hardened Picker access with the dedicated `drivdoli_use_picker` capability: administrators are enabled by default and Shop Managers can be enabled explicitly.
* Limited the Picker DOM observer to the WooCommerce product-data area instead of scanning the full WordPress admin page.
* Fixed per-product download-name inheritance so an empty product field continues to follow the global default.
* Picker now reads the current per-product download name immediately, including unsaved field changes.
* Added App ID validation, complete uninstall cleanup for new settings/capabilities, and refreshed Google setup documentation.
* Verified compatibility with WordPress 7.1.2 and WooCommerce 11.1.2.

= 2.2.6 =
* Verified compatibility with WordPress 7.1.2 and WooCommerce 11.1.2.
* Hardened product-editor asset loading by using the current admin screen, including new-product screens.
* Revalidated the classic product editor hooks, Google Drive download redirect filter and HPOS compatibility declaration against WooCommerce 11.1.2.

= 2.2.5 =
* Verified compatibility with WordPress 7.1 and WooCommerce 11.1.
* Updated plugin compatibility metadata without changing runtime behavior.

= 2.2.4 =
* Declared compatibility with WordPress 7.0 and WooCommerce 11.0.
* Prevented the Lite runtime from loading when Drive Downloads Pro is already active.
* Corrected the connection status when a stored refresh token cannot be decrypted.
* Hardened request handling and refreshed the bundled translation metadata.

= 2.2.3 =
* Fixed the OAuth fallback when Pro is installed but its commercial runtime is inactive.
* Prevented new Client Secrets and OAuth tokens from being stored with reversible base64 encoding.
* Automatically migrates legacy base64-protected credentials to authenticated encryption when available.
* OAuth connection now fails safely if the server cannot store tokens securely.


= 2.2.2 =
* Added a step-by-step Google Drive API setup video to the WordPress.org plugin description.
* Updated the Drive Downloads Pro comparison with the latest reliability, subscription, multi-account, operations and security improvements.

= 2.2.1 =
* Expanded the settings interface to the full available WordPress admin width.
* Updated the main heading area with the Drive Downloads Pro gradient header style.
* Migrated the default OAuth callback to `wcgdf_oauth_callback` while retaining the previous callback for compatibility.
* Removed legacy custom redirect URL handling without deleting existing OAuth tokens.
* Added a Google Drive API setup video to the WordPress.org description.
* Updated the Drive Downloads Pro feature comparison with the latest access, subscription, multi-account, reliability and security improvements.

= 2.2.0 =
* Redesigned the settings screen to match the modern visual language of Drive Downloads Pro.
* Added a clearer Google account connection card with separate account and OAuth token details.
* Reorganized Google Cloud credentials and WooCommerce download defaults into responsive settings cards.
* Modernized notices, documentation and Pro upgrade sections without adding external assets.
* Redesigned the Drive Lite product-data tab to match the Pro product editor panel.
* Improved the Google Drive picker button layout and mobile behavior in WooCommerce download rows.
* Updated Spanish, French and Portuguese translations.

= 2.1.4 =
* Removed visual focus and active effects from links, buttons and form controls across the plugin settings interface.
* Prevented WordPress admin focus styles from changing borders, shadows, colors or rounded corners after clicking.
* Kept each control visually identical to its resting state while focused or pressed.
* Fixed the “Open documentation” button so it stays inside its card on mobile screens.

= 2.1.3 =
* Refined the “Explore Drive Downloads Pro” button in the upgrade banner.
* Preserved clear white text and consistent colors on hover, focus and click.
* Removed the exaggerated vertical movement and reduced the button shadow.
* Kept the button shape, spacing and rounded border unchanged during interaction.

= 2.1.2 =
* Audited and synchronized every translatable string used by the plugin.
* Completed and reviewed the bundled Spanish, French and European Portuguese translations.
* Localized the WooCommerce row actions generated by the Google Drive picker.
* Added correct singular and plural handling for access-token expiry messages.
* Removed obsolete translation entries and rebuilt all PO, MO and POT files.
* Improved consistency in labels, technical messages and plugin metadata.

= 2.1.1 =
* Removed the extra WordPress focus ring from primary action buttons.
* Kept primary buttons fully rounded with a consistent single border while clicking or focusing.
* Preserved the existing colors, dimensions and hover styling.

= 2.1.0 =
* Standardized the Google connection button across available, unavailable and connected states.
* Kept identical width, height, padding, alignment and rounded shape in every state.
* Removed hover, focus and active visual changes so the button keeps its design while interacting.
* Prevented WordPress admin styles from overriding the button border radius after clicking.
* Kept the connection button responsive at full width on smaller screens.

= 2.0.11 =
* Kept the Google connection button fully rounded while clicking, focusing or changing connection state.

= 2.0.10 =
* Kept the Google connection button visually unchanged on hover, focus and click.
* Preserved the same border, background, shadow and dimensions in enabled, disabled and connected states.

= 2.0.9 =
* Kept the Google connection button border visible while clicking or focusing.
* Prevented WordPress interaction styles from changing the button outline.

= 2.0.8 =
* Matched the available, unavailable and connected Google button states to the same dimensions and alignment.
* Kept the connection button responsive at full width on mobile screens.

= 2.0.7 =
* Refined the Google connection button so enabled, disabled and connected states keep the same size and visual structure.
* Added a restrained hover, clearer disabled styling and a subtle connected indicator.

= 2.0.6 =
* Improved the Connect with Google button hover, focus and pressed states for clearer feedback and better contrast.

= 2.0.5 =
* Updated every Drive Downloads Pro link to the official homepage.
* Redesigned the Pro upgrade banner with clearer feature and migration information.
* Hidden the Google Drive selector button until credentials and the Google connection are verified.
* Kept the native WooCommerce remove action unchanged.
* Confirmed compatibility with Drive Downloads Pro 2.4.0 migration and conflict prevention.

= 2.0.4 =
* Declared compatibility with WordPress 7.0 and WooCommerce 10.9.
* Added the native WooCommerce dependency header and declared HPOS compatibility.
* Hardened Google Picker AJAX authorization by validating the exact product being edited.
* Improved encrypted credential storage while retaining compatibility with existing saved credentials.
* Cleared stale OAuth tokens when OAuth credentials or the callback URL changes.
* Revoked the refresh token when disconnecting the Google account.

= 2.0.3 =
* Forced WooCommerce to redirect Google Drive/Docs URLs instead of trying to proxy remote Drive files through the server.
* Loaded bundled plugin translations from the languages folder.

= 2.0.2 =
* Hardened the admin connection card rendering so Google profile data is inserted safely.
* Kept the Google picker button disabled while the picker window is open to avoid duplicate picker windows.
* Reduced the OAuth scope to Drive read-only for the Lite workflow.
* Corrected the connection card CSS class while keeping backward compatibility with the previous typo.

= 2.0.1 =
* Improved marketing-oriented description for the plugin page on WordPress.org.
* Simplified and clarified the “External services” section to focus on how the plugin connects to your own Google app and links to official documentation.
* Minor wording and documentation refinements to better explain the difference between Lite and Pro.

= 2.0.0 =
* First public release of Drive Downloads Lite.
* Google OAuth connection and token storage.
* Google Drive picker integration in the WooCommerce product editor.
* Automatic insertion of Drive folder/file URLs into WooCommerce downloads.
* Pro upgrade banner on the settings page.

== Upgrade Notice ==

= 2.2.8 =
Updates the public Lite/Pro comparison and upgrade messaging for the current Pro delivery modes: Direct Download, private Google Drive access and public-link delivery.

= 2.2.7 =
Google Picker/security update: adds App ID and resource-key support, uses the narrower `drive.file` scope for new connections, hardens product-editor token access, and fixes per-product download-name inheritance. Existing Google connections are not disconnected automatically.

= 2.2.6 =
Compatibility refresh for WordPress 7.1.2 and WooCommerce 11.1.2, with more reliable product-editor asset loading.

= 2.2.5 =
Compatibility metadata updated for WordPress 7.1 and WooCommerce 11.1 after reviewing the current plugin APIs and runtime behavior.

= 2.2.4 =
Compatibility and reliability update for WordPress 7.0, WooCommerce 11.0 and sites that switch between the Lite and Pro editions.

= 2.2.3 =
Fixes Lite/Pro OAuth fallback and prevents OAuth credentials or tokens from being stored with reversible base64 encoding.

= 2.2.1 =
Uses the full WordPress admin width, adds the Pro gradient header and migrates OAuth to the shared Pro-compatible callback without deleting existing tokens.

= 2.2.0 =
Modernizes the settings screen, product tab and Google Drive picker controls to match the current Drive Downloads Pro interface.

= 2.1.4 =
Removes focus and active visual changes throughout the settings interface and fixes the documentation button overflow on mobile.

= 2.1.3 =
Improves the Drive Downloads Pro banner button by preserving text contrast and removing excessive hover movement and shadow.

= 2.1.2 =
Completes and synchronizes the bundled Spanish, French and European Portuguese translations, including picker actions and token-expiry messages.

= 2.1.1 =
Keeps primary action buttons fully rounded and removes the extra focus border shown by WordPress after clicking.

= 2.1.0 =
Standardizes the Google connection button and preserves its dimensions, border and rounded shape before, during and after connecting.

= 2.0.11 =
Keeps the Google connection button border radius unchanged during every interaction.

= 2.0.10 =
Keeps the Google connection button styling completely stable during all mouse and keyboard interactions.

= 2.0.9 =
Keeps the Google connection button border visible while clicking and focusing.

= 2.0.8 =
Keeps the available and connected Google button states exactly the same size.

= 2.0.7 =
Improves the Google connection button styling while keeping all connection states visually consistent.

= 2.0.6 =
Improves the Connect with Google button interaction and visual feedback in the Drive Lite settings screen.

= 2.0.5 =
Corrects website links, improves the Pro banner and hides the Drive selector until Google is fully connected. Compatible with Drive Downloads Pro 2.4.0.

= 2.0.4 =
Compatibility and security hardening for WordPress 7.0 and WooCommerce 10.9. Reconnect Google only if you change the OAuth Client ID, Client Secret or redirect URL.

= 2.0.3 =
Compatibility update for WooCommerce downloadable products using Google Drive URLs.

= 2.0.2 =
Security and UI hardening update for the admin connection card and Google Drive picker.

= 2.0.1 =
Readme and documentation improvements for clearer onboarding and external services explanation.

= 2.0.0 =
Initial release. Safe to install on WooCommerce stores that need simple Google Drive download links without advanced access control.
