=== RentNest Core ===
Contributors: wpwheels
Tags: rental, property, flats, booking, block
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Flats, availability and inquiries for the RentNest theme. Kept in a plugin so your
flats and inquiries survive a theme change.

== Post types ==
flat           Public. Archive at /flats/. Supports title, editor, excerpt, featured image, revisions.
flat_inquiry   Private (Flats → Inquiries). Stores booking requests / future inquiries / waiting list.

== Flat fields (post meta, prefix fr_) ==
Listing & availability: (floor: see Floors below), status, available_from, reserved_mode, intro
Rent & deposit: rent, deposit, currency
Layout & specs: bedrooms, bathrooms, area, area_unit, kitchen_living, furnishing
Utilities: parking, water, electricity, internet, facilities (one per line)
Rules: house_rules (one per line), max_occupants
Media: gallery (attachment IDs)
All fields are defined once in includes/fields.php, registered with show_in_rest
(usable by the REST API and block bindings), and editable in the "Flat details" meta box.
Add or change fields with the rentnest_core_fields filter.

== Statuses ==
available → "Available now", Book now
occupied → "Currently occupied", button disabled
soon → "Available from <date>", Inquire now (date required; move-in must be on/after it)
reserved → "Reservation pending", Register interest or disabled (owner's choice)
maintenance → "Temporarily unavailable", button disabled
Every status change is logged (Availability history box).

== Booking rules ==
- The button state is read from the database, and the form handler checks the status again
  on submit, so stale pages or forced requests are rejected with a "conflict" message.
- Submitting never creates a tenancy or changes a flat's status. The owner reviews each
  inquiry (New / Contacted / Approved / Rejected / Closed + notes).
- The owner is emailed (site admin email; change with the rentnest_core_owner_email filter).
- Spam: a hidden honeypot field, and each visitor (by a hash of their IP) may send 3 requests
  per 10 minutes; more get a "please wait" message. Change with the rentnest_core_inquiry_limit
  filter, which returns [ max, seconds ].
- Only Editors and Administrators (edit_others_posts) can see Flats → Inquiries.

== Privacy and uninstall ==
- Tools → Export / Erase Personal Data finds inquiries by the applicant's email address.
  Erasing deletes those inquiries.
- Settings → Privacy → Policy guide has suggested text for your privacy policy.
- Deleting the plugin removes all inquiries and the plugin's settings. Flats, floors and
  photos are kept as site content.

== Blocks (category "Flats") ==
flat-status, flat-cta, flat-facts, flat-field, flat-backdrop, floor-stack, flat-gallery, inquiry-form
All are server-rendered. Editor/admin scripts are built from assets/js into assets/build.
floor-stack can be limited to chosen floors (Floors setting). Its options are the floors that
published flats use, read live from GET /wp-json/rentnest-core/v1/floors; nothing checked shows every floor.

== Floors ==
Floors are a taxonomy ("flat_floor"), managed like categories under Flats → Floors. Each floor
has a name and a number (0 = ground, negatives = basements) that orders the house. Pick a flat's
floor in the Floors panel of the flat editor; a flat sits on one floor (the last one ticked
wins) and gets the default floor if none is ticked. Deleting a floor moves its flats to the
default floor. The floor's number is mirrored into the flat's fr_floor meta for ordering,
#floor-N anchors and the blocks; it is not edited in the Flat details box.
Developers: rentnest_core_floors(), rentnest_core_set_flat_floor(), filter rentnest_core_floors.

== Demo content ==
wp rentnest-core demo            One flat per floor (all fields, photos, gallery), six blog posts,
                                 and Home/Blog pages set as the front and posts pages.
wp rentnest-core demo --reset    Remove earlier demo content first (only items it created).
Options: --only=flats|posts, --no-pages (leave Reading settings alone). Uses photos from the
uploads folder when present, otherwise draws placeholder images.

On a live site use the bundled export instead: Tools → RentNest demo → Import demo content
(or wp rentnest-core demo --xml). It reads demo/rentnest-demo.xml, adds the photos from
demo/images/ (nothing is downloaded), relinks featured images and galleries, puts each flat on
its floor, and can set Home/Blog as the front and posts pages. Items whose slug already exists
are skipped, so running it again is safe. "Remove demo content" on the same screen deletes only
what the demo created. The XML is a standard WordPress export, but the WordPress Importer
plugin cannot fetch its photos, so use the RentNest demo screen.

== Not included yet ==
Tenant / contract records, contract-expiry reminders and the owner overview dashboard from the
requirements document. The data model leaves room for them as a separate "tenancy" post type.
