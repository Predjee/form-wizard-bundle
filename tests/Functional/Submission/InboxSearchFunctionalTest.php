<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use Yiggle\Hive\Submission\Application\Search\AnswerSearchText;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Submission\SearchableInbox;

final class InboxSearchFunctionalTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $searchText = self::getContainer()->get(AnswerSearchText::class);
        self::assertInstanceOf(AnswerSearchText::class, $searchText);
        SearchableInbox::create($this->em, $searchText);
    }

    #[DataProviderExternal(SearchableInbox::class, 'searches')]
    public function testTheSearchFindsWhatEditorsSee(string $search, int $found): void
    {
        $this->client->request('GET', '/admin/api/hive/forms/' . SearchableInbox::FORM . '/submissions', [
            'search' => $search,
        ]);

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame($found, $body['total'] ?? null, $search);
    }
}
