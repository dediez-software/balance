<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Integration;

use App\Security\Application\Integration\AccountReported;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use PHPUnit\Framework\TestCase;

class AccountReportedTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testPayloadMatchesTheContract(): void
    {
        $event = new AccountReported(
            accountId: '3f1a1b1e-1c9d-4f7a-9c1e-2b3c4d5e6f70',
            accountRef: '8de87304-f72e-4a62-bca9-313b27d068f3',
            name: 'Hoteles Ejemplo',
            active: true,
            type: 'Standard',
            consultantAccountId: null,
        );

        $this->assertSame('platform.account.reported', AccountReported::type());
        $this->assertSame(1, AccountReported::version());
        $this->assertSame('3f1a1b1e-1c9d-4f7a-9c1e-2b3c4d5e6f70', $event->aggregateId());
        $this->assertSame('8de87304-f72e-4a62-bca9-313b27d068f3', $event->accountRef());
        $this->assertSame($this->fixture(), $event->payload());
    }

    public function testFromAccount(): void
    {
        $consultant = AccountMother::consultantAccount();
        $account = AccountMother::fromNameWithConsultant('Hoteles Ejemplo', $consultant->id());
        $account->linkReference('erp-account-1');

        $event = AccountReported::fromAccount($account);

        $this->assertSame((string) $account->id(), $event->aggregateId());
        $this->assertSame('erp-account-1', $event->accountRef());
        $this->assertSame('Hoteles Ejemplo', $event->name);
        $this->assertTrue($event->active);
        $this->assertSame('Standard', $event->type);
        $this->assertSame((string) $consultant->id(), $event->consultantAccountId);
    }

    public function testARemovedAccountIsNotActive(): void
    {
        $account = AccountMother::removedLinkedTo('Hoteles Ejemplo', 'erp-account-1');

        $this->assertFalse(AccountReported::fromAccount($account)->active);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/platform-account-reported-v1.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
