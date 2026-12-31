# How can readers compare and buy products in a guide?

Link products in the [post editor](COMMERCE_GUIDES.md) and use **Stores → Configuration → Third Party → Blog Article → Buying Guide Shopping** to choose comparison criteria and optional offers for a store view. Readers can compare catalog values, review alternative items and add just the products they select.

Forma Editorial Studio for Magento 2 · `thirdparty/module-blog-article` · `ThirdParty_BlogArticle` · 2.36.0 (unreleased) · Magento Open Source or Adobe Commerce 2.4.8+ in the 2.4.x line with `magento/framework` ^103.0.8 and PHP ≥ 8.3.

## How do I choose the comparison attributes?

Public attribute comparison and adding selected products to the cart are enabled by default. Substitute and accessory offers are disabled by default. Product attributes must have **Comparable on Storefront** and **Visible on Catalog Pages on Storefront** enabled. Supported inputs are text, dropdown, multiselect and boolean. Values come from the catalog for the selected store view. Leave **Category Comparison Profiles** empty to try the first five qualifying fields in catalog position order. This automatic selection skips rows with no values.

For a more useful guide, choose three to five attributes that matter for the purchase. For example, use the following JSON if your catalog category 12 contains chairs and you store dimensions in centimeters.

```json
[
  {
    "category": 12,
    "attributes": {"width": "cm", "seat_height": "cm", "material": ""},
    "rules": [
      {"attribute": "width", "operator": "lte", "value": 60, "label": "For narrow rooms"},
      {"attribute": "material", "operator": "eq", "value": "Oak", "label": "For an oak interior"}
    ]
  },
  {"category": 0, "attributes": {"color": "", "material": ""}}
]
```

- Use a numeric catalog category ID. The first profile whose category is assigned directly to every visible article product wins. Category 0 is the fallback. Each category can appear once.
- List one to five attribute codes in display order. Units are display suffixes. Store values in a consistent unit before adding a suffix. The module performs no unit conversions.
- Each profile can contain up to five optional rules. Use `lte` and `gte` with numbers or `eq` for exact text, including translated option labels. A matching saleable card shows the reason alongside the catalog value.
- Public attributes with missing values show **Unknown** and cannot match a recommendation. Private fields stay hidden even if a profile names them.

With two or more visible products, expand **Compare products** and select **Show differences only**. Product names and SKUs remain visible for identification. At widths up to 767 px, readers can choose a pair and compare values vertically by field. Without JavaScript, readers can scroll through the complete table.

## How can shoppers narrow down a guide?

With JavaScript enabled, **Find your match** uses the labels from the guide’s active comparison profile. It appears when at least two primary product cards are visible and a saleable product matches a rule for a public attribute. Give each shopping need a distinct label. Rules with the same label form one option, satisfied by any of those rules.

In the chair example above, select **For narrow rooms** to find chairs at most 60 cm wide. Add **For an oak interior** to find chairs that also have the material **Oak**. With a filter active, the count includes only saleable primary products that meet **every** selected condition. A missing value cannot satisfy its rule. Clearing all filters restores every primary card, including unavailable products. Substitutes and accessories stay outside the count.

If no product matches, uncheck one condition or choose **Clear filters**. Filtering affects the primary cards only. The comparison table, offers and purchase selections remain intact. The finder keeps its choices on the current page and sends no tracking events for those choices. The store’s existing [consent rules](ANALYTICS.md) still apply to product interactions.

## How do I approve substitutes and accessories?

Both offer settings default to off. Review the merchant-maintained product links in the catalog before enabling either setting. Enabling a setting approves that type of link for all covered guides in the store view.

- **Offer Up-Sells as Alternatives** shows saleable Up-Sells for a visible product that is currently unavailable. A disabled or hidden source never appears. **Available to order** reflects Magento saleability and can include backorders. It makes no promise about physical stock. Stock status alone never marks a product as discontinued.
- **Offer Compatible Cross-Sells** shows saleable Cross-Sells for an available product. Confirm compatibility yourself. A commonly purchased accessory may not fit every configuration.

For each of the first eight visible article products, the guide checks the first eight links by catalog position. It shows up to two qualifying offers, excludes primary products and avoids duplicate offers. It checks website assignment and visibility for the active store. Updates leave the article text and its original links intact.

## What if a cart addition fails?

**Allow Adding Selected Products** enables the optional selection panel when there are at least two eligible items or one eligible offer. Only saleable simple products without options that Magento allows buying from a list have checkboxes. Nothing is preselected. Customers can choose one of each item, including an accessory by itself. Other items link to their product pages. Signed previews omit all purchase forms and tracking.

With JavaScript, the browser submits each selected item separately to `POST /blog/shopping/add/`. Each request needs a form key and rechecks the published article, current store, product link, offer role and saleability before Magento saves the item. Successful additions remain in the cart if another fails. Review each message and check **View cart** before retrying an interrupted request. An uncertain result never triggers an automatic retry.

[Commerce analytics](ANALYTICS.md) requires consent. Only successfully added primary article products can receive direct credit. Substitute and accessory selections do not increase the original product’s counts. The report cannot measure an experiment by unique guide session.

## How do I verify or turn off the changes?

Test on staging with two visible items, one missing value and one approved offer. Try a signed preview and a guest cart. Change an offer after loading the page and confirm the old selection is rejected. Review prices for the intended customer groups. Refresh configuration, block and full-page caches after changing profile or attribute settings. Reindex catalog data as needed.

Disable attribute comparisons to keep the basic price, SKU and availability table. Turn off either offer type or the selection panel independently. Existing single-product cart forms continue to work.
