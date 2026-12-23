=== RentNest Core ===
Author URI          : https://wpwheels.com/
Contributors        : wpwheels
Tags                : rental, property, flats, booking, blocks
Requires at least   : 6.6
Tested up to        : 7.2
Stable tag          : 1.0.0
Requires PHP        : 7.4
License             : GPLv2 or later
License URI         : https://www.gnu.org/licenses/gpl-2.0.html

RentNest Core lets you list the flats in your rental house, show live availability and receive booking inquiries, with blocks for the RentNest theme.

== Description ==

RentNest Core adds everything a small rental house needs to WordPress: flats with rent, layout and house rules, floors you can name and order, an availability status for each flat, and an inquiry form that adapts to that status. It is made for the RentNest block theme by wpwheels. Your flats and inquiries are kept in the plugin, so they stay with your site if you change themes.

### Useful Links

- Want to see RentNest in action before installing? [DEMO](https://demo.wpwheels.com/rentnest/)
- Need any help with setup? Check out our [DOCUMENTATION](https://wpwheels.com/wp-documentation/)
- For support, go to our support page [SUPPORT](https://wpwheels.com/support/)
- [Terms and Conditions](https://wpwheels.com/terms-and-conditions/)
- [Privacy Policy](https://wpwheels.com/privacy-policy/)

### What makes RentNest Core special:

* Show live availability: the badge and the booking button always follow the flat's status.
* Receive booking requests, future inquiries and waiting list entries through one form.
* Stay in control: a request never changes a flat's status or creates a tenancy. You review each one.
* Get an email for every inquiry, and follow it up under Flats → Inquiries (New, Contacted, Approved, Rejected or Closed, with notes).
* Name and order your floors, from basements to the top floor.
* Describe each flat in full: rent, deposit, bedrooms, area, furnishing, utilities, facilities, house rules and a photo gallery.
* Keep spam down with a hidden honeypot field and a limit on repeated requests.
* Respect privacy: inquiries work with the WordPress tools for exporting and erasing personal data.
* See when a flat's status changed in its availability history.

### 9 Blocks for Your Flats

Find them in the block editor under the "Flats" category.

* **Flat status** – Shows an availability badge, such as Available now, Currently occupied or Available from a date.
* **Flat booking button** – Shows Book now, Inquire now or a disabled button, depending on the flat's status.
* **Flat facts** – Lists the key facts as a grid, a compact row or a utilities list.
* **Flat field** – Shows one detail of a flat, such as its floor, intro, rent or facilities.
* **Flat slide backdrop** – Adds a full-screen parallax background from the featured image, with the outlined floor number.
* **Flat gallery** – Shows the featured image together with the flat's gallery photos.
* **House floor stack** – Draws the house floor by floor with live status. It can be limited to the floors you choose.
* **Flat inquiry form** – Shows the booking, future inquiry or waiting list form that matches the flat's status.
* **Site logo + transparent logo** – Holds two versions of your logo, so the RentNest theme can show the right one on dark photos and light backgrounds.

### Availability Statuses

* **Available** – Shown as "Available now", with a Book now button.
* **Occupied** – Shown as "Currently occupied", with the button disabled.
* **Available soon** – Shown as "Available from" your date, with an Inquire now button. The move-in date must be on or after that date.
* **Reserved** – Shown as "Reservation pending", with a Register interest button or a disabled button, as you prefer.
* **Under maintenance** – Shown as "Temporarily unavailable", with the button disabled.

### For Developers

Flat fields are post meta with the `fr_` prefix. They are available in the REST API and to block bindings. Use these filters to adapt the plugin:

* `rentnest_core_fields` – Add or change flat fields.
* `rentnest_core_floors` – Change the list of floors.
* `rentnest_core_flat_view` – Change the availability details shown for a flat.
* `rentnest_core_backdrop_fallback` – Set the backdrop image for flats without a photo.
* `rentnest_core_owner_email` – Change who receives inquiry emails.
* `rentnest_core_inquiry_limit` – Change the request limit, as `[ max, seconds ]`.
* `rentnest_core_theme_url` – Change the theme link in the admin notice.

### Connect with our team and community

* **[https://www.facebook.com/groups/wpwheelscommunity/](https://www.facebook.com/groups/wpwheelscommunity/)**
* **[https://www.facebook.com/wpwheels/](https://www.facebook.com/wpwheels/)**
* **[https://twitter.com/wpwheels/](https://twitter.com/wpwheels/)**
* **[https://www.instagram.com/wpwheels/](https://www.instagram.com/wpwheels/)**
* **[https://linkedin.com/company/wpwheels/](https://linkedin.com/company/wpwheels/)**
* **[https://www.tiktok.com/@wpwheels](https://www.tiktok.com/@wpwheels)**
* **[https://www.youtube.com/@WPWheels](https://www.youtube.com/@WPWheels)**

== Installation ==

1. Upload the `rentnest-core` folder to your `/wp-content/plugins/` directory, or upload the plugin's ZIP file under Plugins → Add New → Upload Plugin.
2. Activate RentNest Core through the 'Plugins' menu in WordPress.
3. Install and activate the RentNest theme. Until you do, a notice in the dashboard helps you with it.
4. Name your floors under Flats → Floors.
5. Add your first flat under Flats → Add flat, choose its floor and set its status.

== Frequently Asked Questions ==

= Do I need the RentNest theme? =

The plugin is made for the RentNest theme, which provides the full-screen, floor-by-floor design and the styles for the blocks. With another theme your flats, floors and inquiries still work, but you will need to style the blocks yourself.

= Does a booking request reserve the flat? =

No. A request is saved and emailed to you. The flat's status only changes when you change it.

= Who receives the inquiries? =

They are emailed to the site's administration email address and saved under Flats → Inquiries. Only Editors and Administrators can see them there.

= What happens if a flat's status changes while someone fills in the form? =

The status is checked again when the form is sent. If the flat no longer accepts that request, the visitor is told and nothing is submitted.

= How do floors work? =

Each floor has a name and a number: 0 is the ground floor and negative numbers are basements. A flat sits on one floor. If you delete a floor, its flats move to the default floor.

= Which logo size should I use? =

Any size works. In the RentNest header, logos taller than 80 pixels are scaled down to fit. Without an image, the block shows your WordPress site logo, then the site title.

= How does the plugin handle personal data? =

Inquiries can be found by email address under Tools → Export Personal Data and Tools → Erase Personal Data. Suggested text for your privacy policy is in the policy guide under Settings → Privacy.

= What is removed when I delete the plugin? =

All inquiries and the plugin's settings are deleted. Your flats, floors and photos are kept, so they come back if you install the plugin again.

= Can it manage tenants and contracts? =

Not yet. Tenant records, contract reminders and an owner dashboard are not included.

== Copyright ==

RentNest Core, Copyright (C) 2026, WPWheels https://wpwheels.com/
RentNest Core plugin is distributed under the terms of the GNU GPL.

== Credits ==

RentNest Core does not bundle any third-party libraries.
