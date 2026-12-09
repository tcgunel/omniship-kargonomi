<?php

declare(strict_types=1);

use Omniship\Common\Enum\DimensionUnit;
use Omniship\Common\Enum\ShipmentStatus;
use Omniship\Common\Enum\WeightUnit;
use Omniship\Common\Package;
use Omniship\Kargonomi\Support\Buyer;
use Omniship\Kargonomi\Support\Districts;
use Omniship\Kargonomi\Support\Envelope;
use Omniship\Kargonomi\Support\ErrorMessage;
use Omniship\Kargonomi\Support\LabelParser;
use Omniship\Kargonomi\Support\Offers;
use Omniship\Kargonomi\Support\Packages;
use Omniship\Kargonomi\Support\Phone;
use Omniship\Kargonomi\Support\Provinces;
use Omniship\Kargonomi\Support\StatusMap;
use Omniship\Kargonomi\Support\Turkish;

use function Omniship\Kargonomi\Tests\kgPdf;

describe('Turkish::fold', function () {
    it('folds Turkish letters and case', function (string $input, string $expected) {
        expect(Turkish::fold($input))->toBe($expected);
    })->with([
        ['İSTANBUL', 'istanbul'],
        ['istanbul', 'istanbul'],
        ['ISPARTA', 'isparta'],
        ['Iğdır', 'igdir'],
        ['ÇANKIRI', 'cankiri'],
        ['Şişli', 'sisli'],
        ['ÜSKÜDAR', 'uskudar'],
        ['Gölcük', 'golcuk'],
        ['  Kadıköy  ', 'kadikoy'],
        ['Afyon-Karahisar', 'afyon karahisar'],
        ['Kahramanmaraş ', 'kahramanmaras'],
    ]);
});

describe('Phone::normalize', function () {
    it('reduces Turkish numbers to ten digits', function (?string $input, string $expected) {
        expect(Phone::normalize($input))->toBe($expected);
    })->with([
        ['+90 532 123 45 67', '5321234567'],
        ['0532 123 45 67', '5321234567'],
        ['905321234567', '5321234567'],
        ['(532) 123-4567', '5321234567'],
        ['0090 532 123 45 67', '5321234567'],
        ['12345', '12345'],
        [null, ''],
        ['', ''],
    ]);
});

describe('Buyer', function () {
    it('repeats a single-word name so it has two words', function () {
        expect(Buyer::name('Ayşe'))->toBe('Ayşe Ayşe')
            ->and(Buyer::name('  Ayşe   Yılmaz '))->toBe('Ayşe Yılmaz')
            ->and(Buyer::name('Al'))->toBe('Al Al')
            ->and(Buyer::name('A'))->toBe('A A A');
    });

    it('caps the name at 255 characters', function () {
        expect(mb_strlen(Buyer::name(str_repeat('a', 150) . ' ' . str_repeat('b', 150))))->toBe(255);
    });

    it('pads short addresses with the district and city', function () {
        expect(Buyer::address('No:3', null, 'Kadıköy', 'İstanbul'))->toBe('No:3 Kadıköy İstanbul');
    });

    it('keeps long enough addresses untouched and joins street lines', function () {
        expect(Buyer::address('Örnek Mah. 5. Sok.', 'Daire 7', 'Kadıköy', 'İstanbul'))
            ->toBe('Örnek Mah. 5. Sok. Daire 7');
    });

    it('caps addresses at 512 characters', function () {
        expect(mb_strlen(Buyer::address(str_repeat('ş', 600), null, null, null)))->toBe(512);
    });
});

describe('Packages', function () {
    it('uses the given desi', function () {
        expect(Packages::desi(new Package(weight: 9.0, desi: 2.5)))->toBe(2.5);
    });

    it('takes the larger of weight and volumetric desi', function () {
        expect(Packages::desi(new Package(weight: 2.0, length: 30, width: 20, height: 20)))->toBe(4.0)
            ->and(Packages::desi(new Package(weight: 7.5, length: 30, width: 20, height: 20)))->toBe(7.5);
    });

    it('ignores zero dimensions and never goes below 0.1', function () {
        expect(Packages::desi(new Package(weight: 0.0, length: 0.0, width: 0.0, height: 0.0)))->toBe(0.1)
            ->and(Packages::desi(new Package(weight: 0.04)))->toBe(0.1);
    });

    it('converts grams, pounds and inches', function () {
        expect(Packages::desi(new Package(weight: 1500, weightUnit: WeightUnit::GRAM)))->toBe(1.5)
            ->and(Packages::desi(new Package(
                weight: 0.1,
                length: 10,
                width: 10,
                height: 10,
                dimensionUnit: DimensionUnit::INCH,
            )))->toBe(5.46);
    });

    it('expands quantities into one entry per parcel with content and barcode', function () {
        $rows = Packages::build([
            new Package(weight: 1.0, desi: 2.0, description: 'Kitap', quantity: 2),
            new Package(weight: 3.0),
        ], 'Sipariş içeriği', 'ORD1');

        expect($rows)->toBe([
            ['desi' => 2.0, 'content' => 'Kitap', 'barcode' => 'ORD1-1'],
            ['desi' => 2.0, 'content' => 'Kitap', 'barcode' => 'ORD1-2'],
            ['desi' => 3.0, 'content' => 'Sipariş içeriği', 'barcode' => 'ORD1-3'],
        ]);
    });

    it('uses the bare reference as barcode for a single parcel and omits it without one', function () {
        expect(Packages::build([new Package(weight: 1.0)], 'Ürün', 'ORD1'))
            ->toBe([['desi' => 1.0, 'content' => 'Ürün', 'barcode' => 'ORD1']])
            ->and(Packages::build([new Package(weight: 1.0)], 'Ürün', null))
            ->toBe([['desi' => 1.0, 'content' => 'Ürün']]);
    });

    it('sends one minimal parcel when none is given', function () {
        expect(Packages::build([], 'Ürün', null))->toBe([['desi' => 1.0, 'content' => 'Ürün']]);
    });
});

describe('Provinces', function () {
    it('resolves plate codes by name, Turkish-insensitively', function (string $name, ?int $plate) {
        expect(Provinces::plateFor($name))->toBe($plate);
    })->with([
        ['İstanbul', 34],
        ['ISTANBUL', 34],
        ['istanbul', 34],
        ['Adana', 1],
        ['Iğdır', 76],
        ['IGDIR', 76],
        ['Afyon', 3],
        ['Afyonkarahisar', 3],
        ['Düzce', 81],
        ['34', 34],
        ['Atlantis', null],
    ]);

    it('lists all 81 provinces', function () {
        expect(Provinces::all())->toHaveCount(81);
    });
});

describe('Districts::match', function () {
    $rows = [
        ['id' => 1, 'state_id' => 16, 'name' => 'Osmangazi'],
        ['id' => 2, 'state_id' => 16, 'name' => 'Kestel'],
        ['id' => 3, 'state_id' => 16, 'name' => 'İnegöl'],
    ];

    it('matches by folded name', function () use ($rows) {
        expect(Districts::match($rows, 'INEGÖL', 'Bursa'))->toBe(3)
            ->and(Districts::match($rows, 'kestel', 'Bursa'))->toBe(2);
    });

    it('falls back to the province name, then Merkez', function () {
        $named = [['id' => 10, 'name' => 'Bolu'], ['id' => 11, 'name' => 'Mudurnu']];
        $merkez = [['id' => 20, 'name' => 'Merkez'], ['id' => 21, 'name' => 'Mudurnu']];

        expect(Districts::match($named, 'Merkez', 'Bolu'))->toBe(10)
            ->and(Districts::match($merkez, 'Bolu Merkez', 'Bolu'))->toBe(20)
            ->and(Districts::match($merkez, null, 'Bolu'))->toBe(20);
    });

    it('returns null when nothing fits', function () use ($rows) {
        expect(Districts::match($rows, 'Kadıköy', 'Bursa'))->toBeNull();
    });
});

describe('Offers', function () {
    it('parses numeric prices out of the display strings', function (mixed $price, ?float $expected) {
        expect(Offers::parsePrice($price))->toBe($expected);
    })->with([
        ['22.67 + KDV', 22.67],
        ['1.234,50 + KDV', 1234.5],
        ['22,67', 22.67],
        [18.5, 18.5],
        ['Hizmet Dışı Bölge', null],
        [null, null],
    ]);

    it('reads the offer list under any supported envelope', function (mixed $body) {
        expect(Offers::normalize($body))->toHaveCount(1)
            ->and(Offers::normalize($body)[0]['name'])->toBe('Aras');
    })->with([
        'shipping_provider_with_price' => [['shipping_provider_with_price' => [['id' => 4, 'name' => 'Aras', 'price' => '10 + KDV']]]],
        'data' => [['data' => [['id' => 4, 'name' => 'Aras', 'price' => '10 + KDV']]]],
        'nested data' => [['data' => ['shipping_provider_with_price' => [['id' => 4, 'name' => 'Aras', 'price' => '10 + KDV']]]]],
        'top-level list' => [[['id' => 4, 'name' => 'Aras', 'price' => '10 + KDV']]],
    ]);

    it('picks the cheapest priced offer, skipping Otomatik and unpriced ones', function () {
        $offers = Offers::normalize([
            ['id' => -1, 'name' => 'Otomatik', 'price' => '1.00 + KDV'],
            ['id' => 3, 'name' => 'Yurtiçi', 'price' => '31.50 + KDV'],
            ['id' => 9, 'name' => 'PTT', 'price' => 'Hizmet Dışı Bölge'],
            ['id' => 7, 'name' => 'Sürat', 'price' => '22.67 + KDV'],
        ]);

        expect(Offers::cheapest($offers)['id'] ?? null)->toBe(7);
    });

    it('returns null when no offer has a price', function () {
        expect(Offers::cheapest(Offers::normalize([
            ['id' => -1, 'name' => 'Otomatik', 'price' => '1.00 + KDV'],
            ['id' => 9, 'name' => 'PTT', 'price' => 'Hizmet Dışı Bölge'],
        ])))->toBeNull();
    });
});

describe('StatusMap', function () {
    it('maps every Kargonomi status', function (string $status, ShipmentStatus $expected) {
        expect(StatusMap::map($status))->toBe($expected);
    })->with([
        ['draft', ShipmentStatus::PRE_TRANSIT],
        ['ready', ShipmentStatus::PRE_TRANSIT],
        ['webservice_order_creating', ShipmentStatus::PRE_TRANSIT],
        ['webservice_order_created', ShipmentStatus::PRE_TRANSIT],
        ['webservice_order_failed', ShipmentStatus::FAILURE],
        ['webservice_checking_shipment', ShipmentStatus::IN_TRANSIT],
        ['webservice_shipment_started', ShipmentStatus::IN_TRANSIT],
        ['webservice_shipment_delivered', ShipmentStatus::DELIVERED],
        ['webservice_shipment_not_delivered', ShipmentStatus::FAILURE],
        ['webservice_shipment_returning', ShipmentStatus::RETURNED],
        ['webservice_shipment_missing', ShipmentStatus::FAILURE],
        ['cancelled', ShipmentStatus::CANCELLED],
        ['request_for_cancellation', ShipmentStatus::CANCELLED],
        ['something_new', ShipmentStatus::UNKNOWN],
    ]);

    it('has a Turkish label for every status', function () {
        expect(StatusMap::label('webservice_shipment_delivered'))->toBe('Teslim edildi')
            ->and(StatusMap::label('nope'))->toBeNull();
    });
});

describe('LabelParser', function () {
    it('accepts a raw PDF body', function () {
        expect(LabelParser::parse(kgPdf()))->toBe(kgPdf());
    });

    it('accepts base64 under every supported key', function (string $json) {
        expect(LabelParser::parse($json))->toBe(kgPdf());
    })->with([
        'data.barcode' => [json_encode(['data' => ['barcode' => base64_encode(kgPdf())]])],
        'data' => [json_encode(['data' => base64_encode(kgPdf())])],
        'barcode' => [json_encode(['barcode' => base64_encode(kgPdf())])],
        'pdf' => [json_encode(['pdf' => base64_encode(kgPdf())])],
        'content' => [json_encode(['content' => base64_encode(kgPdf())])],
        'data uri' => [json_encode(['barcode' => 'data:application/pdf;base64,' . base64_encode(kgPdf())])],
        'bare json string' => [json_encode(base64_encode(kgPdf()))],
    ]);

    it('returns null for anything that is not a PDF', function (string $body) {
        expect(LabelParser::parse($body))->toBeNull();
    })->with([
        [''],
        [json_encode(['message' => 'Barkod bulunamadı'])],
        [json_encode(['barcode' => base64_encode('not a pdf')])],
        [json_encode(['barcode' => '!!!'])],
    ]);
});

describe('ErrorMessage::extract', function () {
    it('prefers the first field error', function () {
        expect(ErrorMessage::extract([
            'message' => 'The buyer phone field is required. (and 1 more error)',
            'errors' => ['buyer_phone' => ['Telefon 10 haneli olmalıdır.'], 'buyer_name' => ['x']],
        ]))->toBe('Telefon 10 haneli olmalıdır.');
    });

    it('falls back to message, then error', function () {
        expect(ErrorMessage::extract(['message' => 'Unauthenticated.']))->toBe('Unauthenticated.')
            ->and(ErrorMessage::extract(['error' => 'Bakiye yetersiz']))->toBe('Bakiye yetersiz')
            ->and(ErrorMessage::extract(['errors' => ['a' => 'Tek mesaj']]))->toBe('Tek mesaj')
            ->and(ErrorMessage::extract('nope'))->toBe('');
    });
});

describe('Envelope', function () {
    it('finds the shipment under data, shipment or the top level', function (mixed $body) {
        expect(Envelope::shipment($body)['id'] ?? null)->toBe(55)
            ->and(Envelope::shipmentId($body))->toBe('55');
    })->with([
        [['data' => ['id' => 55]]],
        [['shipment' => ['id' => 55]]],
        [['data' => ['shipment' => ['id' => 55]]]],
        [['id' => 55, 'status' => 'draft']],
    ]);

    it('returns no id when there is none', function () {
        expect(Envelope::shipmentId(['message' => 'ok']))->toBeNull();
    });
});
