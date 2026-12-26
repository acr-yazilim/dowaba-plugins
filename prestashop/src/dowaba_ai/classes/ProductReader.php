<?php
/**
 * DoWaba AI for PrestaShop - Catalog reader
 *
 * Reads products, variants, prices, stock and categories for the assistant.
 * Rule: the assistant sees what a visitor of the shop sees. Inactive, hidden or restricted products
 * are never returned.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaProductReader
{
    public const MAX_VARIANTS = 60;
    public const MAX_DESCRIPTION = 1500;

    /** Matches that are read at most, before the rules below: PrestaShop loads the price of every one. */
    public const MAX_MATCHES = 1000;

    // Where a visitor finds a product. The shop uses the same three rules.
    public const IN_SEARCH = "IN ('both', 'search')";
    public const IN_CATEGORIES = "IN ('both', 'catalog')";
    public const BY_LINK = "<> 'none'";

    /** @var Context */
    private $context;

    /** @var int */
    private $idLang;

    public function __construct(Context $context)
    {
        $this->context = $context;
        $this->idLang = (int) $context->language->id;
    }

    // ---------------------------------------------------------------- search

    /**
     * @return array[] Product rows, best match first
     */
    public function search(string $query, int $idCategory, int $limit): array
    {
        if ('' === $query) {
            $ids = $this->visibleIds(self::IN_CATEGORIES, '1', 'p.id_product DESC', $idCategory, $limit);
        } else {
            $ids = $this->idsByReference($query, self::IN_SEARCH, $idCategory, $limit)
                ?: $this->idsBySearchIndex($query, $idCategory, $limit)
                ?: $this->idsByName($query, $idCategory, $limit);
        }

        $rows = [];
        foreach ($ids as $id) {
            $rows[] = $this->summary(new Product($id, false, $this->idLang));
        }

        return $rows;
    }

    /** The search index of the shop: same words, weights and synonyms as the search box. */
    private function idsBySearchIndex(string $query, int $idCategory, int $limit): array
    {
        $ids = [];
        // The index does not know the category. Read more only when the best matches are not enough.
        foreach ([$idCategory > 0 ? $limit * 5 : $limit, self::MAX_MATCHES] as $size) {
            $found = Search::find($this->idLang, $query, 1, $size, 'position', 'desc', false, false, $this->context);
            $rows = isset($found['result']) && is_array($found['result']) ? $found['result'] : [];
            if (!$rows) {
                break;
            }
            $list = implode(',', array_map('intval', array_column($rows, 'id_product')));
            $ids = $this->visibleIds(self::IN_SEARCH, 'p.id_product IN (' . $list . ')', 'FIELD(p.id_product,' . $list . ')', $idCategory, $limit);
            if (count($ids) >= $limit || count($rows) < $size) {
                break;
            }
        }

        return $ids;
    }

    /** Used when the index finds nothing, e.g. short words. Every word must be in the name. */
    private function idsByName(string $query, int $idCategory, int $limit): array
    {
        $conditions = [];
        foreach (array_slice(preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $word = pSQL(addcslashes($word, '%_\\')); // pSQL() also removes HTML tags
            if ('' !== $word) {
                $conditions[] = "pl.name LIKE '%" . $word . "%'";
            }
        }

        return $conditions ? $this->visibleIds(self::IN_SEARCH, implode(' AND ', $conditions), 'pl.name ASC', $idCategory, $limit) : [];
    }

    /** Exact reference or EAN of a product or of one of its variants. */
    public function idsByReference(string $code, string $visibility = self::BY_LINK, int $idCategory = 0, int $limit = 1): array
    {
        $code = trim(pSQL($code)); // pSQL() also removes HTML tags
        if ('' === $code) {
            return []; // many products have no reference
        }
        $value = "'" . $code . "'";
        $rows = Db::getInstance()->executeS(
            'SELECT id_product FROM `' . _DB_PREFIX_ . 'product` WHERE reference = ' . $value . ' OR ean13 = ' . $value . '
             UNION
             SELECT id_product FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE reference = ' . $value . ' OR ean13 = ' . $value . '
             LIMIT ' . self::MAX_MATCHES
        );
        $list = implode(',', array_map('intval', array_column($rows ?: [], 'id_product')));

        return $list ? $this->visibleIds($visibility, 'p.id_product IN (' . $list . ')', 'p.id_product', $idCategory, $limit) : [];
    }

    /**
     * Products that match and that a visitor finds. Every rule is in the query: a rule that is applied
     * after LIMIT loses products that are for sale.
     *
     * @param string $visibility one of the three constants above
     * @param string $match SQL condition on p (product) or pl (its texts)
     *
     * @return int[]
     */
    private function visibleIds(string $visibility, string $match, string $order, int $idCategory, int $limit): array
    {
        $where = 'product_shop.active = 1 AND product_shop.visibility ' . $visibility . ' AND (' . $match . ')';
        $open = '> 0'; // every category
        if (Group::isFeatureActive()) {
            $open = 'IN (SELECT id_category FROM `' . _DB_PREFIX_ . 'category_group` WHERE id_group = ' . (int) Group::getCurrent()->id . ')';
            // The rule of Product::checkAccessStatic(): one category of the product is open for visitors.
            $where .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` own
                WHERE own.id_product = p.id_product AND own.id_category ' . $open . ')';
        }
        if ($idCategory > 0) {
            // Products of the category and of its sub-categories, when visitors can open them.
            $where .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp
                INNER JOIN `' . _DB_PREFIX_ . 'category` child ON child.id_category = cp.id_category AND child.active = 1
                INNER JOIN `' . _DB_PREFIX_ . 'category` parent ON parent.id_category = ' . $idCategory . ' AND parent.active = 1
                WHERE cp.id_product = p.id_product AND child.id_category ' . $open . ' AND parent.id_category ' . $open . '
                AND child.nleft BETWEEN parent.nleft AND parent.nright)';
        }
        $rows = Db::getInstance()->executeS(
            'SELECT p.id_product FROM `' . _DB_PREFIX_ . 'product` p
             ' . Shop::addSqlAssociation('product', 'p') . '
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.id_product = p.id_product
                AND pl.id_lang = ' . $this->idLang . ' AND pl.id_shop = ' . (int) $this->context->shop->id . '
             WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . (int) ($limit * 2)
        );

        // Ask PrestaShop as well: another module can add its own rule to this function.
        $visible = [];
        foreach ($rows ?: [] as $row) {
            if (count($visible) < $limit && Product::checkAccessStatic((int) $row['id_product'], false)) {
                $visible[] = (int) $row['id_product'];
            }
        }

        return $visible;
    }

    /** Name of one product that a visitor can buy, for the example question of the screen. '' = there is none. */
    public function sampleName(): string
    {
        // The oldest one: a name that changes with every new product would be sent to DoWaba again and again.
        $ids = $this->visibleIds(self::IN_SEARCH, "product_shop.available_for_order = 1 AND pl.name <> ''", 'p.id_product', 0, 1);

        return $ids ? (string) (new Product($ids[0], false, $this->idLang))->name : '';
    }

    // ---------------------------------------------------------------- one product

    /**
     * @throws DowabaApiException 404 when a visitor could not open this product
     */
    public function load(int $idProduct): Product
    {
        if ($idProduct <= 0 || !$this->visibleIds(self::BY_LINK, 'p.id_product = ' . $idProduct, 'p.id_product', 0, 1)) {
            throw new DowabaApiException(404, 'product_not_found', 'Search the product again with psm_product_search.', ['product_id' => $idProduct]);
        }

        return new Product($idProduct, true, $this->idLang);
    }

    public function summary(Product $product): array
    {
        $images = $this->images($product, 1);

        return array_merge(
            [
                'product_id' => (int) $product->id,
                'name' => $product->name,
                'sku' => $product->reference,
            ],
            $this->price($product),
            $this->stock($product),
            [
                'has_variants' => (bool) $product->hasAttributes(),
                'url' => $this->context->link->getProductLink($product),
                'cover' => $images ? $images[0]['full'] : null,
            ]
        );
    }

    public function detail(Product $product): array
    {
        return array_merge($this->summary($product), [
            'short_description' => $this->plainText((string) $product->description_short, 600),
            'description' => $this->plainText((string) $product->description, self::MAX_DESCRIPTION),
            'brand' => $product->id_manufacturer ? (string) Manufacturer::getNameById((int) $product->id_manufacturer) : null,
            'weight' => (float) $product->weight,
            'attributes' => $this->features($product),
            'variants' => $this->variants($product),
            'gallery_images' => $this->images($product, 8),
        ]);
    }

    /** Product features such as "Composition: Cotton". */
    public function features(Product $product): array
    {
        $features = [];
        foreach ($product->getFrontFeatures($this->idLang) as $feature) {
            $name = $feature['name'];
            $features[$name] = isset($features[$name]) ? $features[$name] . ', ' . $feature['value'] : $feature['value'];
        }

        return $features;
    }

    /**
     * Sizes, colours and other combinations. Empty for a simple product.
     */
    public function variants(Product $product): array
    {
        $variants = [];
        foreach ($product->getAttributeCombinations($this->idLang) as $row) {
            $id = (int) $row['id_product_attribute'];
            if (!isset($variants[$id])) {
                if (count($variants) >= self::MAX_VARIANTS) {
                    continue;
                }
                $variants[$id] = ['variant_id' => $id, 'label' => [], 'sku' => $row['reference']];
            }
            $variants[$id]['label'][] = $row['group_name'] . ': ' . $row['attribute_name'];
        }
        foreach ($variants as $id => $variant) {
            $variant['label'] = implode(', ', $variant['label']);
            $variants[$id] = array_merge($variant, $this->price($product, $id), $this->stock($product, $id));
        }

        return array_values($variants);
    }

    /**
     * Price as shown in the shop. Null when the shop hides prices (catalog mode or "show price" off).
     */
    public function price(Product $product, int $idVariant = 0): array
    {
        if (Configuration::isCatalogMode() || !$product->show_price) {
            return ['price' => null, 'price_note' => 'The shop does not publish this price.'];
        }
        $withTax = PS_TAX_INC === (int) Product::getTaxCalculationMethod();
        $variant = $idVariant ?: null; // null = default variant
        $price = Product::getPriceStatic((int) $product->id, $withTax, $variant, 2);
        $regular = Product::getPriceStatic((int) $product->id, $withTax, $variant, 2, null, false, false);

        $result = [
            'price' => (float) $price,
            'currency' => $this->context->currency->iso_code,
            'tax_included' => $withTax,
        ];
        if ($regular > $price) {
            $result['regular_price'] = (float) $regular;
        }

        return $result;
    }

    public function stock(Product $product, int $idVariant = 0): array
    {
        $quantity = (int) StockAvailable::getQuantityAvailableByProduct((int) $product->id, $idVariant ?: null);
        // Back-orders allowed, or stock management switched off in the shop.
        $sellsWithoutStock = (bool) Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock((int) $product->id));

        return [
            'stock' => $quantity,
            'in_stock' => $quantity > 0,
            'can_order' => !Configuration::isCatalogMode() && $product->available_for_order && ($quantity > 0 || $sellsWithoutStock),
        ];
    }

    // ---------------------------------------------------------------- categories

    /**
     * Direct children of a category. 0 = the main categories of the shop menu.
     */
    public function categories(int $idParent): array
    {
        $idHome = (int) $this->context->shop->getCategory();
        $idParent = $idParent > 0 ? $idParent : $idHome;
        if ($idParent !== $idHome && !$this->isOpenBranch($idParent, $idHome)) {
            return [];
        }
        // PrestaShop reads the shop from the context. Its fourth argument is only a part of the cache name.
        $rows = Category::getChildren($idParent, $this->idLang, true) ?: [];
        $open = $this->openCategories(array_map('intval', array_column($rows, 'id_category')));

        $categories = [];
        foreach ($rows as $row) {
            $id = (int) $row['id_category'];
            if (!in_array($id, $open, true)) {
                continue;
            }
            $categories[] = [
                'category_id' => $id,
                'name' => $row['name'],
                'parent_id' => $idParent,
                'url' => $this->context->link->getCategoryLink($id),
            ];
        }

        return $categories;
    }

    /**
     * True when a visitor can walk from the shop menu to this category. PrestaShop does not close the
     * children of a closed category, so every category on the way is checked.
     */
    private function isOpenBranch(int $idCategory, int $idHome): bool
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.id_category, c.active FROM `' . _DB_PREFIX_ . 'category` c
             INNER JOIN `' . _DB_PREFIX_ . 'category` child ON child.id_category = ' . $idCategory . '
             INNER JOIN `' . _DB_PREFIX_ . 'category` home ON home.id_category = ' . $idHome . '
             WHERE c.nleft <= child.nleft AND c.nright >= child.nright AND c.nleft > home.nleft AND c.nright < home.nright'
        ) ?: [];
        $ids = array_map('intval', array_column($rows, 'id_category'));

        return $ids && !in_array('0', array_map('strval', array_column($rows, 'active')), true)
            && !array_diff($ids, $this->openCategories($ids));
    }

    /**
     * Keeps the categories a visitor without an account may open. Shops can reserve a category for one
     * customer group, e.g. for resellers. Same rule as Category::checkAccess(), but with one query.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    private function openCategories(array $ids): array
    {
        if (!$ids || !Group::isFeatureActive()) {
            return $ids;
        }
        $rows = Db::getInstance()->executeS(
            'SELECT id_category FROM `' . _DB_PREFIX_ . 'category_group`
             WHERE id_group = ' . (int) Group::getCurrent()->id . ' AND id_category IN (' . implode(',', $ids) . ')'
        );

        return array_map('intval', array_column($rows ?: [], 'id_category'));
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Images, cover first. DoWaba sends "cover" and "full" as a photo in the chat.
     * Themes name their image sizes differently, so the size is chosen by width.
     */
    private function images(Product $product, int $limit): array
    {
        $rows = Image::getImages($this->idLang, (int) $product->id) ?: [];
        usort($rows, function ($a, $b) {
            return [(int) $b['cover'], (int) $a['position']] <=> [(int) $a['cover'], (int) $b['position']];
        });

        $rewrite = $product->link_rewrite;
        if (is_array($rewrite)) {
            $rewrite = $rewrite[$this->idLang] ?? reset($rewrite);
        }

        $images = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $images[] = [
                'full' => $this->photoUrl((string) $rewrite, (int) $row['id_image'], 500),
                'thumb' => $this->photoUrl((string) $rewrite, (int) $row['id_image'], 200),
            ];
        }

        return $images;
    }

    /** A shop can lack the resized files (new theme, only WebP files): then the original photo is sent. */
    private function photoUrl(string $rewrite, int $idImage, int $minWidth): string
    {
        $size = $this->imageSize($minWidth);
        if (null !== $size && !is_file(_PS_IMG_DIR_ . 'p/' . Image::getImgFolderStatic($idImage) . $idImage . '-' . $size . '.jpg')) {
            $size = null;
        }

        return $this->context->link->getImageLink($rewrite, (string) $idImage, $size);
    }

    /** Smallest product image size that is at least this wide, otherwise the widest one. */
    private function imageSize(int $minWidth): ?string
    {
        $chosen = null;
        foreach (ImageType::getImagesTypes('products', true) as $type) { // widest first
            if (null === $chosen || (int) $type['width'] >= $minWidth) {
                $chosen = $type['name'];
            }
        }

        return $chosen;
    }

    private function plainText(string $html, int $maxLength): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text, 'UTF-8') > $maxLength ? mb_substr($text, 0, $maxLength, 'UTF-8') . '...' : $text;
    }
}
