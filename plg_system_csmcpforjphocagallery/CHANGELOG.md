# MCP for Phoca Gallery — Changelog

## 📝 Unreleased (ships with this add-on's next release)

- 🐛 **Installing or updating this add-on no longer empties your site's cache.** It now refreshes only what a new add-on needs, so what other extensions keep in Joomla's cache, such as Login as User's pending one-time links, stays where it is.

## 🔒 Version 1.0.1 (December 22, 2026)

Security and bug-fix release. Updating is recommended, above all on Joomla 5. Tested with **Phoca Gallery 5.1.3** on Joomla 5.4 and **6.1.9** on Joomla 6.2, the versions Phoca's update feed gives each.

### 🐛 Fixed

- **New folders on Joomla 5.** With Phoca Gallery 5.1.3, making a folder stopped with "Call to undefined method PhocaGalleryFile::hardenFolder()": in the folder tool, a category with a new upload folder, and an upload into a new folder. Phoca Gallery 5.1 has no folder hardening; the folder now gets an `index.html`, as Phoca Gallery's own Create folder does there. On Phoca Gallery 6.1.3 and later nothing changes. A folder that 1.0.0 left without its `index.html` gets one the next time it is used.
- **A folder nothing can be written in** (a "Folder permissions" setting without the right to open it) is now reported instead of being called created.
- **A category change that this add-on refuses**, for example one without a title, no longer leaves its new upload folder behind.

### 🔒 Security (independent review)

- **Avatars get the same checks as gallery images.** They only went through Phoca Gallery's own upload check, which on 5.1, or with re-encoding switched off, keeps code hidden in a picture.
- **Hidden code:** as well as `<?php`, a picture with PHP's short tags or a `<script>` in it is refused, and PHP's own parser checks that nothing in the file could run.
- **Huge pictures:** a small file that declares a huge picture is refused before it is decoded, instead of using up the server's memory.
- **A picture must be what its name says:** a png sent as `.jpg` is refused, with the right ending in the message.
- **YouTube imports:** tags are stripped from the title and description, and the thumbnail is checked like an upload. Phoca Gallery before 6.1.7 fetches from YouTube without checking the server's certificate; the import and the health check now say so.
- A path through a broken link is refused, and so is a folder named "Thumbs" in any mix of capitals; browsing and Multiple Add skip those too.

### 📝 Changed

- `check_phocagallery_health` says when this Phoca Gallery does not re-encode uploads or harden new folders, because the version has no such setting (before 6.1.4) or because it is switched off.
- The descriptions no longer say that Phoca Gallery cleans every upload (5.1 doesn't) or that its maximum resolution applies: Phoca Gallery has the setting, but its upload check doesn't enforce it. That check's scan for HTML reads a single byte, so 1.0.0's notes were wrong to count on it too.

## 🚀 Version 1.0.0 (December 15, 2026)

First release. 46 tools for **Phoca Gallery** (`com_phocagallery`), built and tested against **Phoca Gallery 6.1.8** (the latest release) on Joomla 6.2.2. Free, because Phoca Gallery is free.

### ✨ New

- **Categories** — list (also as a tree), read and create or change them with every field of the category form: front-end view / upload / delete rights, owner, upload folder, category image, geo, metadata; publish, approve, delete (refused while a category still has subcategories or images, as in Phoca Gallery) and batch move / copy / access level / language.
- **Images** — list (filter by category with subcategories, tag, state, owner, or images whose file or thumbnails are missing), read and create or change them with every field of the image form: tags, two links, geo, a YouTube video, VirtueMart / Phoca Cart product, metadata; publish, approve, delete and batch move / copy.
- **Uploads** — `upload_phocagallery_image` sends the file through Phoca Gallery's own upload check (type, maximum size and resolution, re-encoding as its settings say, scan for HTML) and Joomla's own check for code in uploads, and can add it to a category in the same call. An existing file is never overwritten, and a name keeps only its last extension.
- **Multiple Add** — `add_phocagallery_images_from_folder` turns folders into categories and their images into gallery images, with an optional numbered title.
- **Thumbnails** — make missing ones, remake them all after a size change, delete them, or rotate an image's thumbnails.
- **YouTube and Imgur imports**, using Phoca Gallery's own import code.
- **Folders** — browse `images/phocagallery` (with which images use each file) and create folders with Phoca Gallery's folder hardening.
- **Comments and ratings** for categories and images: list, edit, publish, delete; also post a comment or a vote as your own account, with Phoca Gallery's one-per-member rule.
- **Tags**, **user avatars and approval** (including "Approve all"), **styles (CSS)**, **ordering**, **Options** (every setting with its label and allowed values), a **health check** and a **redacted table reader**.

### 🔒 Safety

- Phoca Gallery's thumbnail code ends the request when called the administrator's way; the tools make thumbnails the way its front-end upload does, so a call always returns.
- Phoca Gallery's image save drops an image's tags when they are not sent; every change here keeps them.
- Phoca Gallery's Imgur import first removes **every** image in the category, uploaded ones included. The tool lists what would go and refuses while the category has uploaded images, unless you say otherwise.
- Deleting an image keeps the thumbnails while another image still uses the same file (Phoca Gallery deletes them anyway), and removes the deleted images' leftover tag links, comments and ratings.
- Image links take only http(s) addresses and link titles lose quotes and tags (Phoca Gallery prints them into the page unescaped). Video addresses must be YouTube addresses.
- Every path stays inside `images/phocagallery`. Style CSS can't contain PHP tags. API keys show only as set / not set, and settings that weaken upload safety need a Super User.

### 🔒 Security (independent review before the first release, December 15, 2026)

- An uploaded file keeps only its last extension (`photo.php.jpg` is saved as `photo-php.jpg`), and Joomla's own upload check runs on the file after Phoca Gallery's, so a file with code in it is refused whatever Phoca Gallery's re-encode setting is. Names starting with `watermark` are kept for Phoca Gallery's watermark images.
- New folders, wherever they are made (upload, a category's upload folder, the folder tool, the YouTube import), get plain names only: never `.htaccess`, `web.config`, a name starting or ending with a dot, or `thumbs`.
- Titles, geo titles, meta texts, author and rights of images and categories, tag titles and comment titles are stored as plain text, as Joomla's form does for them. Category latitude and longitude must be numbers.
- Titles and descriptions from an Imgur album are stored as plain text, and an imported image whose address isn't on Imgur stays unpublished. The YouTube import doesn't write over an existing file and doesn't leave a broken download behind.
- Posting a comment or a vote needs Create on Phoca Gallery, two calls at once can't add a second one for the same member, and clearing another member's avatar needs Delete, as in Phoca Gallery's Users screen. Listing styles counts as a change, because it adds the CSS files it finds.
- Settings that hold a size or a count must be whole numbers, other text settings lose double quotes, and the YouTube SSL setting needs a Super User. The table reader can't sort by a hidden column.

### 🚫 Left out

- Picasa import (Google closed the API), Facebook import and Facebook users (the token comes from Facebook's sign-in popup in a browser), the Themes screen (its install task has no code behind it in 6.1.8), Cooliris (the service closed). Options → Permissions is covered by MCP for J's own permission tools.
