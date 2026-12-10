<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\AccountConsultantStatusChanged;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReferenceLinked;
use App\Security\Domain\Model\Account\AccountRegistered;
use App\Security\Domain\Model\Account\AccountRestored;
use App\Security\Domain\Model\Account\AccountType;
use App\Shared\Domain\Event\DomainEventId;
use PHPUnit\Framework\TestCase;

class AccountEventsTest extends TestCase
{
    public function testAccountRegisteredFromLegacyConsultantPayloadIsConsultant(): void
    {
        $event = $this->rebuildAccountRegistered(['consultant' => true]);

        $this->assertTrue($event->consultant());
        $this->assertSame(AccountType::Consultant, $event->type());
    }

    public function testAccountRegisteredFromLegacyNonConsultantPayloadIsStandard(): void
    {
        $event = $this->rebuildAccountRegistered(['consultant' => false]);

        $this->assertSame(AccountType::Standard, $event->type());
    }

    public function testAccountRegisteredFromLegacyPayloadWithoutConsultantIsStandard(): void
    {
        $event = $this->rebuildAccountRegistered([]);

        $this->assertFalse($event->consultant());
        $this->assertSame(AccountType::Standard, $event->type());
    }

    public function testAccountRegisteredFromPayloadWithType(): void
    {
        $event = $this->rebuildAccountRegistered(['consultant' => true, 'type' => 'Consultant']);

        $this->assertSame(AccountType::Consultant, $event->type());
    }

    public function testAccountRegisteredPayloadRoundTripKeepsTypeAndConsultant(): void
    {
        $event = new AccountRegistered(
            accountId: AccountId::generate(),
            name: 'Acme',
            active: true,
            consultant: true,
            type: AccountType::Consultant,
        );

        $payload = $event->payload();
        $rebuilt = AccountRegistered::rebuildFromPayload($event->id(), $event->occurredOn(), $payload);

        $this->assertSame('Consultant', $payload['type']);
        $this->assertTrue($payload['consultant']);
        $this->assertTrue($rebuilt->consultant());
        $this->assertSame(AccountType::Consultant, $rebuilt->type());
    }

    public function testAccountConsultantStatusChangedFromLegacyConsultantPayloadIsConsultant(): void
    {
        $event = $this->rebuildAccountConsultantStatusChanged(['consultant' => true]);

        $this->assertSame(AccountType::Consultant, $event->type());
    }

    public function testAccountConsultantStatusChangedFromLegacyNonConsultantPayloadIsStandard(): void
    {
        $event = $this->rebuildAccountConsultantStatusChanged(['consultant' => false]);

        $this->assertSame(AccountType::Standard, $event->type());
    }

    public function testAccountConsultantStatusChangedFromPayloadWithType(): void
    {
        $event = $this->rebuildAccountConsultantStatusChanged(['consultant' => true, 'type' => 'Consultant']);

        $this->assertSame(AccountType::Consultant, $event->type());
    }

    public function testAccountConsultantStatusChangedPayloadRoundTripKeepsTypeAndConsultant(): void
    {
        $event = new AccountConsultantStatusChanged(
            accountId: AccountId::generate(),
            consultant: false,
            type: AccountType::Standard,
        );

        $payload = $event->payload();
        $rebuilt = AccountConsultantStatusChanged::rebuildFromPayload($event->id(), $event->occurredOn(), $payload);

        $this->assertSame('Standard', $payload['type']);
        $this->assertFalse($payload['consultant']);
        $this->assertFalse($rebuilt->consultant());
        $this->assertSame(AccountType::Standard, $rebuilt->type());
    }

    public function testAccountReferenceLinkedPayloadRoundTrip(): void
    {
        $event = new AccountReferenceLinked(
            accountId: AccountId::generate(),
            accountRef: 'erp-account-1',
        );

        $rebuilt = AccountReferenceLinked::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

        $this->assertTrue($event->accountId()->equals($rebuilt->accountId()));
        $this->assertSame('erp-account-1', $rebuilt->accountRef());
    }

    public function testAccountRestoredPayloadRoundTrip(): void
    {
        $event = new AccountRestored(
            accountId: AccountId::generate(),
        );

        $rebuilt = AccountRestored::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

        $this->assertTrue($event->accountId()->equals($rebuilt->accountId()));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rebuildAccountRegistered(array $payload): AccountRegistered
    {
        return AccountRegistered::rebuildFromPayload(
            DomainEventId::generate(),
            new \DateTimeImmutable(),
            ['accountId' => (string) AccountId::generate(), 'name' => 'Acme', 'active' => true, ...$payload],
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rebuildAccountConsultantStatusChanged(array $payload): AccountConsultantStatusChanged
    {
        return AccountConsultantStatusChanged::rebuildFromPayload(
            DomainEventId::generate(),
            new \DateTimeImmutable(),
            ['accountId' => (string) AccountId::generate(), ...$payload],
        );
    }
}
