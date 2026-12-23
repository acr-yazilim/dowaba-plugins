<?php
/**
 * Dowaba AI Connector — who is the person that writes in the chat?
 *
 * A phone number or an e-mail address that somebody types in a chat proves nothing: everybody can type
 * the number of another person. Only the number of a WhatsApp sender is proven. DoWaba takes it from the
 * signed WhatsApp message and fills `identity_channel` and `identity_phone` ({{user.channel}} and
 * {{user.phone}} in the manifest). The AI cannot write these fields.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\Customer\Model\Config\Share;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class CustomerIdentity
{
    /** More addresses than this with the same last digits: the search is given up and nobody is chosen. */
    private const MAX_CANDIDATES = 500;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Phone $phone,
        private readonly Share $accountShare,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Digits of the proven WhatsApp number, or an empty string.
     *
     * In other channels a number is only a typed text or a caller ID, which can be faked.
     *
     * @param array $body fields of the request body
     */
    public function verifiedPhone(array $body): string
    {
        $phone = $body['identity_phone'] ?? '';
        if (($body['identity_channel'] ?? '') !== 'whatsapp' || !is_scalar($phone)) {
            return '';
        }
        $digits = $this->phone->digits((string) $phone);

        return strlen($digits) >= Phone::MIN_DIGITS ? $digits : '';
    }

    /**
     * The one active customer account with this number. If two accounts have it, nobody is chosen.
     *
     * Only an address in the customer's own name counts. A gift goes to another person, and that person
     * must not see the account of the buyer.
     */
    public function findCustomerId(string $verifiedPhone): ?int
    {
        // The database finds the numbers with the same last digits. Phone::matches() then compares completely.
        // In a short number the last digits must not reach into the country code (3 digits at most): the second
        // account with the number would not be found.
        $length = min(7, strlen($verifiedPhone) - 3);
        $ending = implode('[^0-9]*', str_split(substr($verifiedPhone, -$length))) . '[^0-9]*$';

        // Two queries: in one query with a join, MySQL reads all customers first. In a shop with 400,000
        // addresses that takes ten times longer.
        $connection = $this->resource->getConnection();
        $addresses = $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resource->getTableName('customer_address_entity'),
                    ['parent_id', 'telephone', 'country_id', 'firstname', 'lastname']
                )
                ->where('telephone REGEXP ?', $ending)
                ->limit(self::MAX_CANDIDATES + 1)
        );
        if (count($addresses) > self::MAX_CANDIDATES) {
            return null;
        }
        $addresses = array_filter($addresses, fn(array $address): bool => $this->phone->matches(
            $verifiedPhone,
            (string) $address['telephone'],
            (string) $address['country_id']
        ));
        if (!$addresses) {
            return null;
        }

        $select = $connection->select()
            ->from($this->resource->getTableName('customer_entity'), ['entity_id', 'firstname', 'lastname'])
            ->where('entity_id IN (?)', array_column($addresses, 'parent_id'))
            ->where('is_active = ?', 1);
        if ($this->accountShare->isWebsiteScope()) {
            // Every website has its own accounts, so the accounts of the other websites are strangers.
            $select->where('website_id = ?', (int) $this->storeManager->getStore()->getWebsiteId());
        }
        $customers = $connection->fetchAssoc($select); // customer ID => row

        $found = [];
        foreach ($addresses as $address) {
            $customer = $customers[$address['parent_id']] ?? null;
            if ($customer !== null && $this->isSameName(
                $address['firstname'] . $address['lastname'],
                $customer['firstname'] . $customer['lastname']
            )) {
                $found[(int) $customer['entity_id']] = true;
            }
        }

        return count($found) === 1 ? array_key_first($found) : null;
    }

    /**
     * Capital letters and spaces do not matter. Turkish has four letters i (I, ı, İ, i), they count as one.
     * A name without a letter ("-", ".") is a placeholder and proves nothing.
     */
    public function isSameName(string $a, string $b): bool
    {
        $simple = static fn(string $name): string => mb_strtolower(
            str_replace(['I', 'ı', 'İ'], 'i', (string) preg_replace('/\s+/u', '', $name)),
            'UTF-8'
        );

        return preg_match('/\p{L}/u', $a) === 1 && $simple($a) === $simple($b);
    }
}
