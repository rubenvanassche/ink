<?php

use App\Contacts\VCard;

function vcard(string ...$lines): string
{
    return implode("\r\n", ['BEGIN:VCARD', 'VERSION:3.0', ...$lines, 'END:VCARD'])."\r\n";
}

it('reads the names, the UID and a birthday with a year', function () {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'FN:Jan Peeters', 'BDAY;VALUE=date:1980-05-17', 'UID:A1B2'));

    expect($card->uid)->toBe('A1B2')
        ->and($card->fullName)->toBe('Jan Peeters')
        ->and($card->firstName)->toBe('Jan')
        ->and($card->isGroup)->toBeFalse()
        ->and($card->isCompany)->toBeFalse()
        ->and($card->birthday->month)->toBe(5)
        ->and($card->birthday->day)->toBe(17)
        ->and($card->birthday->year)->toBe(1980)
        ->and($card->unreadableBirthday)->toBeNull();
});

it('reads every birthday form', function (string $line, int $month, int $day, ?int $year) {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'FN:Jan Peeters', $line, 'UID:A1'));

    expect([$card->birthday?->month, $card->birthday?->day, $card->birthday?->year])->toBe([$month, $day, $year]);
})->with([
    'plain' => ['BDAY:1980-05-17', 5, 17, 1980],
    'with VALUE=date' => ['BDAY;VALUE=date:1980-05-17', 5, 17, 1980],
    'with VALUE=DATE in capitals' => ['BDAY;VALUE=DATE:1980-05-17', 5, 17, 1980],
    'year omitted by Apple' => ['BDAY;X-APPLE-OMIT-YEAR=1604:1604-05-17', 5, 17, null],
    'the placeholder year 1604 without the parameter' => ['BDAY:1604-05-17', 5, 17, null],
    'the placeholder year with VALUE=date' => ['BDAY;VALUE=date:1604-11-02', 11, 2, null],
    'the omitted year is another year' => ['BDAY;X-APPLE-OMIT-YEAR=1900:1900-05-17', 5, 17, null],
    'the omit parameter does not match the year' => ['BDAY;X-APPLE-OMIT-YEAR=1604:1980-05-17', 5, 17, 1980],
    'basic format' => ['BDAY:19800517', 5, 17, 1980],
    'without a year' => ['BDAY:--05-17', 5, 17, null],
    'without a year, basic format' => ['BDAY:--0517', 5, 17, null],
    'with a time' => ['BDAY:1980-05-17T00:00:00Z', 5, 17, 1980],
    'with a group prefix' => ['item1.BDAY:1980-05-17', 5, 17, 1980],
    'on 29 February without a year' => ['BDAY:--02-29', 2, 29, null],
]);

it('skips a birthday it cannot read and keeps its shape without the digits', function (string $line, string $shape) {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'FN:Jan Peeters', $line, 'UID:A1'));

    expect($card->birthday)->toBeNull()
        ->and($card->unreadableBirthday)->toBe($shape);
})->with([
    'text' => ['BDAY:mid May', 'BDAY:mid May'],
    'a day that does not exist' => ['BDAY:1980-02-30', 'BDAY:nnnn-nn-nn'],
    'a month that does not exist' => ['BDAY;VALUE=date:1980-13-01', 'BDAY;VALUE=date:nnnn-nn-nn'],
    '29 February in a year that is not a leap year' => ['BDAY:1981-02-29', 'BDAY:nnnn-nn-nn'],
    'a European date' => ['BDAY:17/05/1980', 'BDAY:nn/nn/nnnn'],
]);

it('has no birthday without BDAY', function () {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'FN:Jan Peeters', 'UID:A1'));

    expect($card->birthday)->toBeNull()
        ->and($card->unreadableBirthday)->toBeNull();
});

it('unfolds folded lines', function () {
    $card = VCard::parse(vcard('N:Van den Broeck;Anne', ' -Sophie;;;', 'FN:Anne-Sophie Van den', "\t Broeck", 'BDAY;X-APPLE-OMIT-YEA', ' R=1604:1604-03-09', 'UID:A1'));

    expect($card->firstName)->toBe('Anne-Sophie')
        ->and($card->fullName)->toBe('Anne-Sophie Van den Broeck')
        ->and($card->birthday->month)->toBe(3)
        ->and($card->birthday->year)->toBeNull();
});

it('reads escaped characters', function () {
    $card = VCard::parse(vcard('N:Peeters\, junior;Jan\;Piet;;;', 'FN:Jan\, de \\\\ derde\nlijn', 'UID:A1'));

    expect($card->firstName)->toBe('Jan;Piet')
        ->and($card->fullName)->toBe('Jan, de \\ derde lijn');
});

it('reads line endings with only a line feed', function () {
    $card = VCard::parse("BEGIN:VCARD\nVERSION:3.0\nN:Peeters;Jan;;;\nFN:Jan Peeters\nBDAY:1980-05-17\nUID:A1\nEND:VCARD\n");

    expect($card->firstName)->toBe('Jan')
        ->and($card->birthday->day)->toBe(17);
});

it('takes the first word of the full name when the card has no first name', function () {
    $card = VCard::parse(vcard('N:Peeters;;;;', 'FN:Meester Peeters', 'UID:A1'));

    expect($card->firstName)->toBe('Meester')
        ->and($card->fullName)->toBe('Meester Peeters');
});

it('builds the full name from N when the card has no FN', function () {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'UID:A1'));

    expect($card->fullName)->toBe('Jan Peeters');
});

it('reads a list with its members', function () {
    $card = VCard::parse(vcard(
        'N:Ink Gezin;;;;',
        'FN:Ink Gezin',
        'X-ADDRESSBOOKSERVER-KIND:group',
        'X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:A1B2',
        'X-ADDRESSBOOKSERVER-MEMBER:URN:UUID:C3D4',
        'UID:G1',
    ));

    expect($card->isGroup)->toBeTrue()
        ->and($card->fullName)->toBe('Ink Gezin')
        ->and($card->members)->toBe(['A1B2', 'C3D4']);
});

it('uses the whole name of a company card as its first name', function () {
    $card = VCard::parse(vcard('N:;;;;', 'FN:Bakkerij De Molen', 'ORG:Bakkerij De Molen;', 'X-ABShowAs:COMPANY', 'BDAY:1990-09-01', 'UID:A1'));

    expect($card->isCompany)->toBeTrue()
        ->and($card->firstName)->toBe('Bakkerij De Molen')
        ->and($card->birthday->year)->toBe(1990);
});

it('takes the company name when a card has no other name', function () {
    $card = VCard::parse(vcard('N:;;;;', 'ORG:Bakkerij De Molen;Verkoop', 'UID:A1'));

    expect($card->fullName)->toBe('Bakkerij De Molen');
});

it('ignores a quoted colon in a parameter', function () {
    $card = VCard::parse(vcard('N:Peeters;Jan;;;', 'FN:Jan Peeters', 'X-SOCIALPROFILE;type="x:y";x-user=jan:x-apple:jan', 'BDAY:1980-05-17', 'UID:A1'));

    expect($card->birthday->day)->toBe(17);
});
