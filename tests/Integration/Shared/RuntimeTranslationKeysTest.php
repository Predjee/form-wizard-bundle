<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Shared;

use Symfony\Component\Finder\Finder;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Notification\Application\Mail\Confirmation\ConfirmationResult;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeRegistry;
use Yiggle\Hive\Ordering\Application\Admin\ExtraPayment\ExtraPaymentKind;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Pricing\Application\OrderSummary\OrderSummaryNoticeKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tax\Application\Regime\EuVat\EuVatRegime;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

/**
 * Keys the code puts together from a prefix and a value: every value it can take has a translation in English and
 * Dutch. A new place that builds a key fails until its values are listed here.
 */
final class RuntimeTranslationKeysTest extends IntegrationTestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    /**
     * Private helpers that prefix the key their callers pass: file => [method, prefix, domain].
     */
    private const array HELPERS = [
        'src/Payment/Infrastructure/Sulu/PaymentSubmissionDetailContributor.php' => ['trans', 'yiggle_hive.submission.inbox.detail.', 'admin'],
        'src/Payment/Infrastructure/Sulu/MoneySectionActions.php' => ['trans', 'yiggle_hive.submission.inbox.detail.', 'admin'],
        'src/Payment/Infrastructure/Sulu/PaymentMoneySection.php' => ['trans', 'yiggle_hive.submission.inbox.detail.', 'admin'],
        'src/Ordering/UserInterface/Controller/Admin/OfflinePaymentAdminController.php' => ['trans', 'yiggle_hive.commerce.offline_payment.', 'admin'],
        'src/Ordering/UserInterface/Controller/Admin/RefundAdminController.php' => ['trans', 'yiggle_hive.commerce.refund.', 'admin'],
        'src/Ordering/Application/Invoice/InvoiceDocument.php' => ['trans', 'yiggle_hive.commerce.invoice.', 'yiggle_hive'],
        'src/Ordering/Infrastructure/Sulu/Inbox/ExtraPaymentDetailContributor.php' => ['trans', 'yiggle_hive.commerce.extra_payment.', 'admin'],
        'src/Submission/UserInterface/Form/Type/FileUploadType.php' => ['message', 'yiggle_hive.upload.validation.', 'yiggle_hive'],
        'src/Submission/UserInterface/Controller/Admin/CancelSubmissionAdminController.php' => ['trans', 'yiggle_hive.submission.inbox.cancel.', 'admin'],
    ];

    public function testEveryPlaceThatBuildsAKeyIsCovered(): void
    {
        $covered = array_keys($this->valuesByPrefix());
        $uncovered = [];
        foreach (self::builtPrefixes() as $prefix => $file) {
            if (! \in_array($prefix, $covered, true)) {
                $uncovered[] = $prefix . ' (' . $file . ')';
            }
        }

        self::assertSame([], $uncovered, 'List the values these keys are built from in valuesByPrefix().');
    }

    public function testEveryKeyBuiltFromAValueExists(): void
    {
        foreach ($this->valuesByPrefix() as $prefix => [$domain, $values]) {
            foreach ($values as $value) {
                self::ask($prefix . $value, $domain);
            }
        }
    }

    public function testEveryKeyAHelperIsCalledWithExists(): void
    {
        $dynamic = [];
        foreach (self::HELPERS as $file => [$method, $prefix, $domain]) {
            foreach (self::firstArguments((string) file_get_contents(self::ROOT . '/' . $file), $method) as $argument) {
                if (preg_match('/^\'([a-z0-9_.]+)\'\s*\.\s*\$/', $argument, $built) === 1) {
                    $dynamic[] = $prefix . $built[1];

                    continue;
                }
                preg_match_all('/\'([a-z0-9_.]+)\'/', $argument, $literals);
                self::assertNotSame([], $literals[1], \sprintf('%s passes %s to %s(); write the key out.', $file, $argument, $method));
                foreach ($literals[1] as $literal) {
                    self::ask($prefix . $literal, $domain);
                }
            }
        }

        $covered = array_keys($this->valuesByPrefix());
        self::assertSame([], array_values(array_diff(array_unique($dynamic), $covered)), 'List the values these keys are built from in valuesByPrefix().');
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        $missing = StrictTranslator::missing();
        sort($missing);
        self::assertSame([], $missing, 'Translations missing; add them to translations/*.en.yaml and *.nl.yaml.');
    }

    private function formPaidOnline(): Form
    {
        $form = new Form('paid_online');
        $this->em->persist($form);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00')));
        $this->em->flush();

        return $form;
    }

    /**
     * @return array<string, array{string, list<string>}> prefix => [domain, every value appended to it]
     */
    private function valuesByPrefix(): array
    {
        // The test kernel registers example field types of a host; those bring their own translations.
        $fieldTypes = self::service(FieldTypeRegistryInterface::class);
        $mailTypes = self::service(LifecycleMailTypeRegistry::class);
        $taxNames = [EuVatRegime::TAX_NAME, TaxDecision::TAX];
        $unavailable = [CapacityService::CLOSED, CapacityService::FULL, 'sold_out'];

        return [
            // The admin JavaScript names the general mail variables the server lists; a paid online form gets them all.
            'yiggle_hive.form.mail_variables.' => ['admin', self::service(MailVariableBuilder::class)->generalVariableNames($this->formPaidOnline())],
            'yiggle_hive.form.field.type.' => ['admin', array_values(array_filter(array_map(strval(...), array_keys($fieldTypes->all())), static fn (string $key): bool => ! str_starts_with($key, 'acme_')))],
            'yiggle_hive.form.field.tax.' => ['admin', ['none', ...self::values(TaxCategory::cases())]],
            'yiggle_hive.form.condition.' => ['admin', ['yes', 'no']],
            'yiggle_hive.submission.status.' => ['yiggle_hive', self::values(SubmissionStatus::cases())],
            'yiggle_hive.processing.message.' => ['admin', ['status_mail', ...array_map(strval(...), array_keys($mailTypes->all()))]],
            'yiggle_hive.submission.inbox.resend.' => ['admin', self::values(ConfirmationResult::cases())],
            'yiggle_hive.submission.inbox.detail.document.' => ['admin', self::values(InvoiceType::cases())],
            'yiggle_hive.commerce.extra_payment.notice.' => ['admin', self::values(ExtraPaymentKind::cases())],
            'yiggle_hive.tax.name.' => ['yiggle_hive', $taxNames],
            'yiggle_hive.tax.in_sentence.' => ['yiggle_hive', $taxNames],
            'yiggle_hive.tax.number.' => ['yiggle_hive', $taxNames],
            'yiggle_hive.commerce.discount_series.' => ['admin', ['export_code', 'export_used', 'export_used_on']],
            'yiggle_hive.commerce.extra_payment.dialog.' => ['admin', ['done', 'on_its_way']],
            'yiggle_hive.mail.extra_payment.' => ['yiggle_hive', self::values(ExtraPaymentKind::cases())],
            'yiggle_hive.commerce.payment_status.' => ['yiggle_hive', self::values(PaymentStatus::cases())],
            'yiggle_hive.commerce.payment_fake.' => ['yiggle_hive', array_keys(FakePaymentProvider::OUTCOMES)],
            'yiggle_hive.commerce.payment_retry.not_payable.' => ['yiggle_hive', ['paid', 'other']],
            'yiggle_hive.form.order_summary.notice.' => ['yiggle_hive', [...self::values(OrderSummaryNoticeKind::cases()), 'sold_out_named']],
            'yiggle_hive.submission.capacity.' => ['yiggle_hive', [...array_map(static fn (string $reason): string => $reason . '_title', $unavailable), ...array_map(static fn (string $reason): string => $reason . '_text', $unavailable)]],
            ...array_fill_keys(array_values(array_unique(array_column(self::HELPERS, 1))), ['admin', []]),
        ];
    }

    /**
     * @return array<string, string> prefix => the first file that builds a key from it
     */
    private static function builtPrefixes(): array
    {
        $prefixes = [];
        $finder = new Finder()->files()->in([self::ROOT . '/src', self::ROOT . '/templates'])->name(['*.php', '*.twig']);
        foreach ($finder as $file) {
            preg_match_all('/trans\(\s*\'(yiggle_hive\.[a-z0-9_.]+\.)\'\s*\.|\(\'(yiggle_hive\.[a-z0-9_.]+\.)\'\s*~/', $file->getContents(), $matches);
            foreach (array_filter([...$matches[1], ...$matches[2]]) as $prefix) {
                $prefixes[$prefix] ??= $file->getRelativePathname();
            }
        }

        return $prefixes;
    }

    /**
     * @return list<string> the first argument of every call of the private helper, as written
     */
    private static function firstArguments(string $code, string $method): array
    {
        $arguments = [];
        $offset = 0;
        while (preg_match('/\$this->' . $method . '\(/', $code, $match, \PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1] + \strlen($match[0][0]);
            $offset = $start;
            $depth = 0;
            $quoted = false;
            for ($i = $start, $length = \strlen($code); $i < $length; ++$i) {
                $char = $code[$i];
                if ($char === "'") {
                    $quoted = ! $quoted;
                } elseif (! $quoted && ($char === '(' || $char === '[')) {
                    ++$depth;
                } elseif (! $quoted && ($char === ')' || $char === ']')) {
                    if ($depth === 0) {
                        break;
                    }
                    --$depth;
                } elseif (! $quoted && $char === ',' && $depth === 0) {
                    break;
                }
            }
            $arguments[] = trim(substr($code, $start, $i - $start));
        }

        return $arguments;
    }

    /**
     * @param list<\BackedEnum> $cases
     *
     * @return list<string>
     */
    private static function values(array $cases): array
    {
        return array_map(static fn (\BackedEnum $case): string => (string) $case->value, $cases);
    }

    private static function ask(string $key, string $domain): void
    {
        $translator = StrictTranslator::ofBundle();
        foreach (StrictTranslator::LOCALES as $locale) {
            $translator->trans($key, [], $domain, $locale);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
