<?php

namespace Tests\Unit\Support;

use App\Enums\MerchandiseVatTreatment;
use App\Support\MerchandiseVat;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MerchandiseVatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('merchandise.vat_rate', 0.20);
    }

    /**
     * @return array<string, array{0: float, 1: float}>
     */
    public static function amountProvider(): array
    {
        return [
            'zero' => [0.0, 0.0],
            'twenty' => [20.0, 4.0],
            'rounds half up to two places' => [10.01, 2.0],
        ];
    }

    #[DataProvider('amountProvider')]
    public function test_amount_is_net_times_configured_rate(float $net, float $expected): void
    {
        $this->assertSame($expected, MerchandiseVat::amount($net));
    }

    public function test_gross_adds_vat_to_net(): void
    {
        $this->assertSame(24.0, MerchandiseVat::gross(20.0));
    }

    public function test_included_in_gross_extracts_embedded_vat(): void
    {
        $this->assertSame(4.0, MerchandiseVat::includedInGross(24.0));
        $this->assertSame(0.0, MerchandiseVat::includedInGross(0.0));

        Config::set('merchandise.vat_rate', 0.0);
        $this->assertSame(0.0, MerchandiseVat::includedInGross(24.0));
    }

    public function test_included_in_gross_uses_five_percent_rate(): void
    {
        Config::set('merchandise.vat_rate', 0.05);

        // 48 * 0.05 / 1.05 = 2.2857… → 2.29
        $this->assertSame(2.29, MerchandiseVat::includedInGross(48.0));
    }

    /**
     * @return array<string, array{0: float, 1: MerchandiseVatTreatment, 2: float}>
     */
    public static function memberFacingProvider(): array
    {
        return [
            'plus vat grosses up' => [20.0, MerchandiseVatTreatment::PlusVat, 24.0],
            'inc vat stays' => [20.0, MerchandiseVatTreatment::IncVat, 20.0],
            'no vat stays' => [20.0, MerchandiseVatTreatment::NoVat, 20.0],
        ];
    }

    #[DataProvider('memberFacingProvider')]
    public function test_member_facing_amount_follows_treatment(
        float $catalogue,
        MerchandiseVatTreatment $treatment,
        float $expected,
    ): void {
        $this->assertSame($expected, MerchandiseVat::memberFacingAmount($catalogue, $treatment));
    }

    /**
     * @return array<string, array{0: float, 1: MerchandiseVatTreatment, 2: string}>
     */
    public static function cataloguePriceProvider(): array
    {
        return [
            'zero plus vat stays bare' => [0.0, MerchandiseVatTreatment::PlusVat, '£0.00'],
            'zero inc vat stays bare' => [0.0, MerchandiseVatTreatment::IncVat, '£0.00'],
            'plus vat suffix' => [20.0, MerchandiseVatTreatment::PlusVat, '£20.00 plus VAT'],
            'inc vat suffix' => [20.0, MerchandiseVatTreatment::IncVat, '£20.00 inc VAT'],
            'no vat bare' => [20.0, MerchandiseVatTreatment::NoVat, '£20.00'],
        ];
    }

    #[DataProvider('cataloguePriceProvider')]
    public function test_catalogue_price_labels_follow_vat_treatment(
        float $amount,
        MerchandiseVatTreatment $treatment,
        string $expected,
    ): void {
        $this->assertSame($expected, MerchandiseVat::formatCataloguePrice($amount, $treatment));
    }

    /**
     * @return array<string, array{0: float, 1: MerchandiseVatTreatment, 2: string}>
     */
    public static function memberPriceProvider(): array
    {
        return [
            'plus vat shows gross' => [20.0, MerchandiseVatTreatment::PlusVat, '£24.00'],
            'inc vat shows catalogue' => [20.0, MerchandiseVatTreatment::IncVat, '£20.00'],
            'no vat shows catalogue' => [20.0, MerchandiseVatTreatment::NoVat, '£20.00'],
        ];
    }

    #[DataProvider('memberPriceProvider')]
    public function test_member_price_labels_follow_vat_treatment(
        float $amount,
        MerchandiseVatTreatment $treatment,
        string $expected,
    ): void {
        $this->assertSame($expected, MerchandiseVat::formatMemberPrice($amount, $treatment));
    }

    public function test_included_row_label_quotes_the_configured_percent(): void
    {
        $this->assertSame('Includes VAT (20%)', MerchandiseVat::includedRowLabel());

        Config::set('merchandise.vat_rate', 0.05);
        $this->assertSame('Includes VAT (5%)', MerchandiseVat::includedRowLabel());
    }
}
