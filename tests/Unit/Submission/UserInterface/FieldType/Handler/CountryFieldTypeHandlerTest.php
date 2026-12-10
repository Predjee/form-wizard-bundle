<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Submission\Application\FieldValue\CountryName;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CountryFieldTypeHandler;

final class CountryFieldTypeHandlerTest extends TestCase
{
    public function testTheEuMemberStatesComeFirstAndEveryCountryOnce(): void
    {
        $values = new CountryFieldTypeHandler(new IdentityTranslator())->getFixedOptionValues();

        self::assertSame(EuMemberStates::CODES, \array_slice($values, 0, \count(EuMemberStates::CODES)));
        self::assertContains('US', $values);
        self::assertSame($values, array_values(array_unique($values)));
    }

    public function testTheVisitorSeesEuCountriesAtTheTop(): void
    {
        $options = new CountryFieldTypeHandler(new IdentityTranslator())->buildSymfonyOptions([
            'required' => true,
        ]);

        self::assertSame(EuMemberStates::CODES, $options['preferred_choices']);
        self::assertTrue($options['required']);
    }

    public function testLabelsFollowTheLanguage(): void
    {
        $handler = new CountryFieldTypeHandler(new IdentityTranslator());

        self::assertSame('Belgium', $handler->getFixedOptionLabel('BE', 'en'));
        self::assertSame('België', $handler->getFixedOptionLabel('BE', 'nl'));
        $answer = CountryName::fromValue('BE');
        self::assertInstanceOf(CountryName::class, $answer);
        self::assertSame('België', $answer->trans(new IdentityTranslator(), 'nl'));
        self::assertSame('XX', CountryName::fromValue('XX'));
    }

    public function testALinkFillsInAKnownCountryOnly(): void
    {
        $handler = new CountryFieldTypeHandler(new IdentityTranslator());

        self::assertSame('BE', $handler->prefillValue([], ' be '));
        self::assertNull($handler->prefillValue([], 'XX'));
        self::assertNull($handler->prefillValue([], '<b>'));
    }

    public function testOnlyACountryFieldCanBeTheBillingCountry(): void
    {
        self::assertSame([FieldRole::BillingCountry], FieldRole::forType('country'));
        self::assertSame([FieldRole::FirstName, FieldRole::LastName, FieldRole::BillingRegion, FieldRole::BillingPostalCode, FieldRole::CompanyName, FieldRole::TaxId], FieldRole::forType('text'));
        self::assertSame([], FieldRole::forType('email'));
    }
}
