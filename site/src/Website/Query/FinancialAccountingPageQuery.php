<?php

declare(strict_types=1);

namespace App\Website\Query;

/**
 * @phpstan-type Plan array{name: string, price: int, caption: string, requests: int, featured?: bool}
 * @phpstan-type Feature array{from: string, label: string, confirmed: bool, extra?: bool}
 * @phpstan-type Pricing array{show_addons: bool, plans: non-empty-array<string, Plan>, features: array<int, Feature>}
 * @phpstan-type Questions array<string, array{question: string, answer: string}>
 */
final readonly class FinancialAccountingPageQuery
{
    /**
     * @param Pricing   $pricing
     * @param Questions $faq
     */
    public function __construct(
        private array $pricing,
        private array $faq,
        private bool $storageConfirmed,
        private string $registerUrl,
    ) {
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        $plans = [];
        $included = [];
        foreach ($this->pricing['plans'] as $key => $plan) {
            $included[$key] = true;
            $groups = [];
            foreach ($this->pricing['features'] as $feature) {
                if (!$feature['confirmed']) {
                    continue;
                }

                if (isset($included[$feature['from']])) {
                    $group = ($feature['extra'] ?? false) ? 'extra' : 'included';
                } elseif ($this->pricing['show_addons']) {
                    $group = 'addons';
                } else {
                    continue;
                }

                $groups[$group][] = str_replace('{requests}', self::format($plan['requests']), $feature['label']);
            }
            $plans[] = [
                'name' => $plan['name'],
                'caption' => $plan['caption'],
                'price' => self::format($plan['price']),
                'featured' => $plan['featured'] ?? false,
                'groups' => $groups,
            ];
        }

        $faq = $this->faq;
        if (!$this->storageConfirmed) {
            unset($faq['storage']);
        }
        $prices = array_column($this->pricing['plans'], 'price');
        $names = array_map(static fn (string $name): string => '«'.$name.'»', array_column($plans, 'name'));
        $last = array_pop($names);
        $faq['price']['answer'] = strtr($faq['price']['answer'], [
            '{min}' => self::format(min($prices)),
            '{max}' => self::format(max($prices)),
            '{names}' => implode(', ', $names).' и '.$last,
        ]);

        return [
            'plans' => $plans,
            'professional_name' => $this->pricing['plans']['professional']['name'],
            'faq' => array_values($faq),
            'storage_confirmed' => $this->storageConfirmed,
            'register_url' => $this->registerUrl,
        ];
    }

    private static function format(int $number): string
    {
        return number_format($number, 0, ',', "\u{00A0}");
    }
}
