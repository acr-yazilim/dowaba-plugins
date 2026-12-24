<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Reads products and turns them into the arrays that DoWaba receives.
 *
 * Rule: the chatbot may only see what a visitor finds in the shop. Drafts, private products, password
 * protected products and products with the catalog visibility "Hidden" are never returned.
 */
final class Catalog {

    /** So many search results are checked at once. */
    public const PAGE = 1000;

    /** Finds a product by ID, or null if visitors cannot find it. Orders and carts use this function too. */
    public static function find(int $product_id): ?\WC_Product {
        $product = $product_id > 0 ? wc_get_product($product_id) : null;
        if (!$product instanceof \WC_Product || $product->get_status() !== 'publish') {
            return null;
        }

        // A variation has no page of its own. Visitors find it only if they find its parent product.
        $page = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : $product;
        $post = $page instanceof \WC_Product ? get_post($page->get_id()) : null;
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || $page->get_catalog_visibility() === 'hidden') {
            return null;
        }
        return $product;
    }

    public static function find_by_sku(string $sku): ?\WC_Product {
        return $sku === '' ? null : self::find((int) wc_get_product_id_by_sku($sku));
    }

    /**
     * Searches in name, SKU and description, then in category names.
     *
     * @return \WC_Product[]
     */
    public static function search(string $query, int $limit): array {
        /** @var \WC_Product_Data_Store_CPT $store */
        $store = \WC_Data_Store::load('product');

        // WooCommerce also returns hidden products. Read all results only when the first ones are not enough.
        $found = [];
        foreach ([self::PAGE, null] as $size) {
            $ids   = array_filter($store->search_products($query, '', false, false, $size));
            $found = [];
            foreach (array_chunk($ids, self::PAGE) as $page) {
                $found = array_merge($found, self::ids_in_search(['post__in' => $page, 'orderby' => 'post__in'], $limit));
                if (count($found) >= $limit) {
                    break 2;
                }
            }
            if (count($ids) < self::PAGE) {
                break;
            }
        }

        $categories = count($found) < $limit
            ? get_terms(['taxonomy' => 'product_cat', 'name__like' => $query, 'fields' => 'ids', 'hide_empty' => true])
            : [];
        if (is_array($categories) && $categories) {
            // Filters stay on, so that a translation plugin keeps the products of one language.
            $found = array_merge($found, self::ids_in_search(['suppress_filters' => false], $limit, [['taxonomy' => 'product_cat', 'terms' => $categories]]));
        }

        $products = [];
        foreach (array_unique($found) as $id) {
            $product = self::find($id);
            if ($product && in_array($product->get_catalog_visibility(), ['visible', 'search'], true)) {
                $products[] = $product;
                if (count($products) === $limit) {
                    break;
                }
            }
        }
        return $products;
    }

    /**
     * Products that visitors find in the search of the shop. The database applies the rule before the limit.
     *
     * @return int[]
     */
    private static function ids_in_search(array $args, int $limit, array $categories = []): array {
        return get_posts($args + [
            'post_type'    => 'product',
            'post_status'  => 'publish',
            'has_password' => false,
            'numberposts'  => $limit * 3, // Another plugin can hide some of them while they are read.
            'fields'       => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- WooCommerce stores the visibility as a term.
            'tax_query'    => [...$categories, ['taxonomy' => 'product_visibility', 'field' => 'slug', 'terms' => 'exclude-from-search', 'operator' => 'NOT IN']],
        ]);
    }

    /** The fields that every product answer has. */
    public static function shape(\WC_Product $product): array {
        [$price, $price_max, $original] = self::prices($product);
        $image_id = (int) $product->get_image_id();

        return [
            'product_id'     => $product->get_id(),
            'name'           => self::text($product->get_name()),
            'type'           => $product->get_type(),
            'price'          => $price,
            'price_max'      => $price_max,
            'original_price' => $original,
            'currency'       => get_woocommerce_currency(),
            'stock'          => self::stock($product),
            'in_stock'       => $product->is_in_stock(),
            'url'            => $product->get_permalink(),
            'buy_url'        => self::buy_url($product),
            'thumb'          => self::image($image_id, 'woocommerce_thumbnail'),
            'cover'          => self::image($image_id, 'woocommerce_single'),
        ];
    }

    /** Product page details: text, attributes, pictures and the choices of a variable product. */
    public static function details(\WC_Product $product): array {
        return array_merge(self::shape($product), [
            'description'    => self::text($product->get_description()),
            'short'          => self::text($product->get_short_description()),
            'sku'            => $product->get_sku(),
            'weight'         => $product->get_weight(),
            'attributes'     => self::attributes($product),
            'variations'     => self::variations($product),
            'gallery_images' => self::gallery($product),
        ]);
    }

    /**
     * Prices as the shop shows them, with or without tax.
     *
     * @return array{0: float|null, 1: float|null, 2: float|null} price, highest price of a price range, price before the sale
     */
    private static function prices(\WC_Product $product): array {
        if ($product->is_type('variable')) {
            /** @var \WC_Product_Variable $product */
            if (!$product->get_visible_children()) {
                return [null, null, null];
            }
            $min = (float) $product->get_variation_price('min', true);
            $max = (float) $product->get_variation_price('max', true);
            return [$min, $max > $min ? $max : null, null];
        }

        if ($product->get_price() === '') {
            return [null, null, null]; // No price is set. 0 would mean "free".
        }

        $price    = (float) wc_get_price_to_display($product);
        $original = $product->is_on_sale()
            ? (float) wc_get_price_to_display($product, ['price' => $product->get_regular_price()])
            : null;
        return [$price, null, $original];
    }

    /** Number of items, or null if the shop does not count the stock of this product. */
    public static function stock(\WC_Product $product): ?int {
        return $product->managing_stock() ? (int) $product->get_stock_quantity() : null;
    }

    /** @return array<string, string> attribute name => values, for example "Color" => "Red, Blue" */
    public static function attributes(\WC_Product $product): array {
        $attributes = [];
        foreach (array_keys($product->get_attributes()) as $name) {
            $attributes[self::text(wc_attribute_label($name, $product))] = self::text($product->get_attribute($name));
        }
        return $attributes;
    }

    /** Choices of a variable product. An order needs the product_id of one of these rows. */
    public static function variations(\WC_Product $product): array {
        if (!$product->is_type('variable')) {
            return [];
        }

        $rows = [];
        foreach (array_slice($product->get_visible_children(), 0, 50) as $child_id) {
            $variation = self::find((int) $child_id);
            if ($variation) {
                $rows[] = [
                    'product_id' => $variation->get_id(),
                    'options'    => self::text(wc_get_formatted_variation($variation, true, true, false)),
                    'price'      => self::prices($variation)[0],
                    'stock'      => self::stock($variation),
                    'in_stock'   => $variation->is_in_stock(),
                    'buy_url'    => self::buy_url($variation),
                ];
            }
        }
        return $rows;
    }

    /** Link that puts the product in the cart and opens the checkout. The customer pays in the shop. */
    private static function buy_url(\WC_Product $product): ?string {
        if (!$product->is_type(['simple', 'variation']) || !$product->is_purchasable() || !$product->is_in_stock()) {
            return null;
        }
        return self::checkout_link([$product->get_id() => 1]);
    }

    /**
     * WooCommerce 10 and later have "checkout links": /checkout-link/?products=ID:quantity,ID:quantity
     *
     * @param array<int, int> $quantities product ID => quantity
     */
    public static function checkout_link(array $quantities): ?string {
        if (!$quantities || !class_exists(\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutLink::class)) {
            return null;
        }

        $products = [];
        foreach ($quantities as $product_id => $quantity) {
            $products[] = $product_id . ':' . $quantity;
        }

        return get_option('permalink_structure')
            ? add_query_arg('products', implode(',', $products), home_url('/checkout-link/'))
            : add_query_arg(['checkout-link' => 'true', 'products' => implode(',', $products)], home_url('/'));
    }

    private static function gallery(\WC_Product $product): array {
        $cover_id = (int) $product->get_image_id();
        $ids      = array_unique(array_filter(array_map('intval', array_merge([$cover_id], $product->get_gallery_image_ids()))));

        $gallery = [];
        foreach ($ids as $image_id) {
            $full = self::image($image_id, 'full');
            if ($full) {
                $gallery[] = [
                    'image_id' => $image_id,
                    'is_cover' => $image_id === $cover_id,
                    'position' => count($gallery),
                    'alt'      => (string) get_post_meta($image_id, '_wp_attachment_image_alt', true),
                    'thumb'    => self::image($image_id, 'woocommerce_thumbnail') ?: $full,
                    'medium'   => self::image($image_id, 'woocommerce_single') ?: $full,
                    'full'     => $full,
                ];
            }
        }
        return $gallery;
    }

    private static function image(int $image_id, string $size): ?string {
        return ($image_id ? wp_get_attachment_image_url($image_id, $size) : null) ?: null;
    }

    /** WordPress stores names as HTML ("Tom &amp; Jerry"). The chatbot needs plain text. */
    public static function text(string $html): string {
        return trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
