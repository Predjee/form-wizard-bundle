<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * A receiver codes against the status values the integrations page lists, so the list follows the enum.
 */
final class WebhookStatusDocsTest extends TestCase
{
    private const string DOC = __DIR__ . '/../../../../../docs/user/integrations.md';

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function statusKeys(): iterable
    {
        yield 'submission status' => ['submission.status', array_column(SubmissionStatus::cases(), 'value')];
        yield 'payment status' => ['submission.paymentStatus', array_column(PaymentStatus::cases(), 'value')];
    }

    /**
     * @param list<string> $values
     */
    #[DataProvider('statusKeys')]
    public function testTheDocumentedValuesAreTheEnumCases(string $key, array $values): void
    {
        $text = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(self::DOC));

        self::assertSame(1, preg_match('/`' . preg_quote($key, '/') . '` is one of ((?:`[a-z_]+`(?:, )?)+)\./', $text, $match), sprintf('The integrations page lists the values of `%s`.', $key));
        preg_match_all('/`([a-z_]+)`/', $match[1], $documented);

        self::assertSame($values, $documented[1]);
    }
}
