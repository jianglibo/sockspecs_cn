# Product wear experience editorial field

Domestic-only module `sscn-commerce/includes/wear-experience.php` adds a native
product edit metabox titled 穿着体验. WordPress rich text/media editor saves to
private product meta `_sscn_wear_experience` through WooCommerce's native product
save. Product capability, product-bound nonce and autosave guards apply. Missing
fields preserve content; explicit empty/rich-editor whitespace clears it.

The same titled product tab is added only for nonempty sanitized content (text or
an image). Output supports paragraphs, lists, images and HTML tables. It does not
execute shortcodes or publish private feedback records, PDF attachments, coupons
or order details. No sample content is populated on real products. Staff controls
publication by saving/removing the field on the product.

Local tests cover native saves, empty/save/clear visibility, image-only content,
HTML sanitization, unauthorized/invalid nonce/missing-field preservation, and
unchanged prices/stock; fixtures are deleted after testing.

Deployed release `20261024T235939352724Z` via existing sync script; composer checks
passed. Live browser verified the rich editor on product 55 without modifying
product data. Anonymous product HTML confirms the empty field adds no tab.
Screenshot: task output/wear-experience-editor.png. No feedback content was
published on real products during validation.
