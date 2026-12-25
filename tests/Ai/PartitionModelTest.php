<?php

declare(strict_types=1);

namespace Hypervel\Tests\Ai;

use Hypervel\Ai\Ai;
use Hypervel\Ai\Enums\MessageStatus;
use Hypervel\Context\CoroutineContext;
use Hypervel\Database\QueryException;
use Hypervel\Foundation\Testing\RefreshDatabase;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Str;
use Hypervel\Testbench\Attributes\WithConfig;
use Hypervel\Tests\Ai\Fixtures\Models\AccountConversation;
use Hypervel\Tests\Ai\Fixtures\Models\AccountConversationMessage;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

#[WithConfig('database.connections.testing.foreign_key_constraints', true)]
#[WithConfig('ai.conversations.models.conversation', AccountConversation::class)]
#[WithConfig('ai.conversations.models.message', AccountConversationMessage::class)]
class PartitionModelTest extends TestCase
{
    use RefreshDatabase;

    private const string ACCOUNT_A = '00000000-0000-4000-8000-000000000001';

    private const string ACCOUNT_B = '00000000-0000-4000-8000-000000000002';

    /**
     * Use an application-owned partitioned schema.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/Fixtures/migrations');
    }

    /**
     * Resolve the partition from the current test coroutine.
     */
    protected function setUpInCoroutine(): void
    {
        Ai::resolveConversationPartitionUsing('account_id', static fn (): ?string => CoroutineContext::get('ai-test.account'));
        CoroutineContext::set('ai-test.account', self::ACCOUNT_A);
    }

    public function testQueriesAndRelationshipsStayWithinTheirPartition(): void
    {
        $conversationA = $this->conversation();
        $messageA = $this->message($conversationA);
        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);
        $conversationB = $this->conversation();
        $messageB = $this->message($conversationB);

        $this->assertSame([$conversationB->id], AccountConversation::query()->pluck('id')->all());
        $this->assertSame([$messageB->id], AccountConversationMessage::query()->pluck('id')->all());
        $this->assertSame([$messageB->id], $conversationB->messages()->pluck('id')->all());
        $this->assertTrue($messageB->conversation()->getResults()->is($conversationB));

        CoroutineContext::set('ai-test.account', self::ACCOUNT_A);
        $this->assertSame([$messageA->id], $conversationA->messages()->pluck('id')->all());
        $this->assertTrue($messageA->conversation()->getResults()->is($conversationA));
    }

    #[DataProvider('existingModelOperations')]
    public function testExistingModelsCannotBeUsedInAnotherPartition(string $operation): void
    {
        $conversation = $this->conversation();
        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);
        $conversation->title = 'Changed';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not belong to the current conversation partition');

        $conversation->{$operation}();
    }

    /**
     * Exercise model writes, unscoped refreshes and both relationship entry points.
     */
    public static function existingModelOperations(): array
    {
        return [['save'], ['delete'], ['refresh'], ['messages'], ['participant']];
    }

    public function testAStoredMessageCannotLoadItsConversationInAnotherPartition(): void
    {
        $message = $this->message($this->conversation());
        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);

        $this->expectException(LogicException::class);
        $message->conversation();
    }

    public function testPartitionCannotBeChangedOnAnExistingModel(): void
    {
        $conversation = $this->conversation();
        $conversation->account_id = self::ACCOUNT_B;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be changed');
        $conversation->save();
    }

    public function testRestorationQueriesKeepThePartitionWithoutGlobalScopes(): void
    {
        $conversation = $this->conversation();
        $message = $this->message($conversation);
        $this->assertTrue((new AccountConversation)->newQueryForRestoration($conversation->id)->first()->is($conversation));

        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);

        $this->assertNull((new AccountConversation)->newQueryForRestoration($conversation->id)->first());
        $this->assertNull((new AccountConversationMessage)->newQueryForRestoration([$message->id])->first());
    }

    #[DataProvider('conversationModels')]
    public function testKeyLookupsValidateUuidsAndKeepThePartition(string $modelClass): void
    {
        $conversation = $this->conversation();
        $model = $modelClass === AccountConversation::class ? $conversation : $this->message($conversation);

        $this->assertTrue($modelClass::query()->find($model->id)->is($model));
        $this->assertNull($modelClass::query()->find('not-a-uuid'));

        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);
        $this->assertNull($modelClass::query()->find($model->id));
    }

    /**
     * Provide the route-bindable conversation models.
     */
    public static function conversationModels(): array
    {
        return [[AccountConversation::class], [AccountConversationMessage::class]];
    }

    public function testBothInsertPathsStampBeforeCreatingListeners(): void
    {
        $partitions = [];
        AccountConversation::creating(function (AccountConversation $conversation) use (&$partitions): void {
            $partitions[] = $conversation->account_id;
        });
        $this->conversation();
        $conversation = (new AccountConversation)->forceFill(['id' => (string) Str::uuid7(), 'title' => 'Inserted with saveOrIgnore']);

        $this->assertTrue($conversation->saveOrIgnore());
        $this->assertSame([self::ACCOUNT_A, self::ACCOUNT_A], $partitions);
        $this->assertSame(self::ACCOUNT_A, $conversation->fresh()->account_id);
    }

    public function testCreatingListenerCannotReplaceThePartition(): void
    {
        AccountConversation::creating(static function (AccountConversation $conversation): void {
            $conversation->account_id = self::ACCOUNT_B;
        });

        $this->expectException(LogicException::class);
        $this->conversation();
    }

    public function testCreateRejectsAConflictingPartitionAttribute(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not belong to the current conversation partition');

        AccountConversation::forceCreate([
            'id' => (string) Str::uuid7(),
            'title' => 'Another account',
            'account_id' => self::ACCOUNT_B,
        ]);
    }

    public function testCreatedListenerCanUseRelationshipsAndUpdateTheConversation(): void
    {
        AccountConversation::created(static function (AccountConversation $conversation): void {
            $conversation->messages()->forceCreate([
                'id' => (string) Str::uuid7(),
                'agent' => 'Agent',
                'role' => 'assistant',
                'content' => 'Welcome',
                'attachments' => [],
                'steps' => [],
                'usage' => [],
                'meta' => [],
                'status' => MessageStatus::Completed,
            ]);
            $conversation->title = 'Welcome conversation';
            $conversation->save();
        });

        $conversation = $this->conversation()->fresh();

        $this->assertSame('Welcome conversation', $conversation->title);
        $this->assertSame('Welcome', $conversation->messages()->getResults()->sole()->content);
        $this->assertSame(self::ACCOUNT_A, $conversation->messages()->getResults()->sole()->account_id);
    }

    public function testAnUnresolvedPartitionFailsClosed(): void
    {
        CoroutineContext::forget('ai-test.account');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('could not be resolved');
        AccountConversation::query()->get();
    }

    public function testQueryUpdatesAndDeletesOnlyAffectTheCurrentPartition(): void
    {
        $conversationA = $this->conversation();
        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);
        $conversationB = $this->conversation();
        $messageB = $this->message($conversationB);

        $this->assertSame(1, AccountConversation::query()->update(['title' => 'Changed']));
        $this->assertSame('Conversation', DB::table('agent_conversations')->where('id', $conversationA->id)->value('title'));
        $this->assertSame(1, AccountConversation::query()->delete());
        $this->assertFalse(DB::table('agent_conversation_messages')->where('id', $messageB->id)->exists());
        $this->assertTrue(DB::table('agent_conversations')->where('id', $conversationA->id)->exists());
    }

    public function testMessagesCannotReferenceAnotherPartitionsConversation(): void
    {
        $conversation = $this->conversation();
        CoroutineContext::set('ai-test.account', self::ACCOUNT_B);

        $this->expectException(QueryException::class);
        $this->message($conversation);
    }

    /**
     * Create a conversation owned by the current partition.
     */
    private function conversation(): AccountConversation
    {
        return AccountConversation::forceCreate(['id' => (string) Str::uuid7(), 'title' => 'Conversation']);
    }

    /**
     * Create a stored message through the model's ordinary insert path.
     */
    private function message(AccountConversation $conversation): AccountConversationMessage
    {
        return AccountConversationMessage::forceCreate([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $conversation->id,
            'agent' => 'Agent',
            'role' => 'assistant',
            'content' => 'Hello',
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => [],
            'status' => MessageStatus::Completed,
        ]);
    }
}
