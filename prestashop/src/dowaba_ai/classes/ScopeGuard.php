<?php
/**
 * DoWaba AI for PrestaShop - Permissions
 *
 * Two switches on the module page: "read" (products, orders) and "write" (orders in chat).
 * "write" is off after the installation. The shop owner decides.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaScopeGuard
{
    /**
     * @param string $scope "read" or "write"
     *
     * @throws DowabaApiException when the switch is off
     */
    public static function check(string $scope): void
    {
        if (Configuration::get('DOWABA_AI_SCOPE_' . strtoupper($scope))) {
            return;
        }
        $note = 'write' === $scope
            ? 'Orders in chat are switched off in this shop. Send the product link so the customer can order on the website.'
            : 'The shop owner switched off reading of shop data.';

        throw new DowabaApiException(403, $scope . '_disabled', $note);
    }
}
