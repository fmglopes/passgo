<?php
namespace PassGo\Integration;

/**
 * How a person wants to receive the money for the containers handed in at a staffed point.
 * Cash and bank transfer work at every point. A shop voucher or a loyalty-card credit only make sense
 * when the point belongs to a supermarket chain (institutions.retailer).
 */
class PayoutMethod
{
    const LABELS = [
        'cash'         => 'Cash',
        'transfer'     => 'Bank transfer (Multibanco)',
        'voucher'      => 'Voucher for the shop',
        'loyalty_card' => 'Credit on the loyalty card',
    ];

    const RETAILERS = [
        'continente' => 'Continente',
        'pingo_doce' => 'Pingo Doce',
        'lidl'       => 'Lidl',
        'spar'       => 'SPAR',
    ];

    public static function retailerLabel(?string $retailer): string
    {
        return $retailer !== null && isset(self::RETAILERS[$retailer]) ? self::RETAILERS[$retailer] : '';
    }

    /** Methods a point offers: always cash and transfer; voucher and loyalty card only at a known retailer. */
    public static function allowedFor(?string $retailer): array
    {
        $methods = ['cash', 'transfer'];
        if ($retailer !== null && isset(self::RETAILERS[$retailer])) {
            $methods[] = 'voucher';
            $methods[] = 'loyalty_card';
        }
        return $methods;
    }

    public static function isAllowed($method, ?string $retailer): bool
    {
        return is_string($method) && in_array($method, self::allowedFor($retailer), true);
    }

    /** Text for the form and the ticket; names the chain for voucher and loyalty card. */
    public static function label(?string $method, ?string $retailer = null): string
    {
        if ($method === null || !isset(self::LABELS[$method])) {
            return '';
        }
        $chain = self::retailerLabel($retailer);
        if ($chain !== '' && $method === 'voucher') {
            return 'Voucher for ' . $chain;
        }
        if ($chain !== '' && $method === 'loyalty_card') {
            return 'Credit on the ' . $chain . ' loyalty card';
        }
        return self::LABELS[$method];
    }
}
