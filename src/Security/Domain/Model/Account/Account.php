<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupId;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\AggregateRoot;

class Account implements \Stringable
{
    use AggregateRoot;

    /**
     * @param DomainEvent[] $events
     */
    public function __construct(
        protected AccountId $id,
        protected string $name = '',
        protected bool $active = false,
        protected bool $removed = false,
        array $events = [],
        protected \DateTimeImmutable $registeredAt = new \DateTimeImmutable('NOW'),
        protected ?\DateTimeImmutable $removedAt = null,
        protected ?EmissionFactorGroupId $emissionFactorGroupId = null,
        protected AccountType $type = AccountType::Standard,
        protected ?AccountId $consultantAccountId = null,
        protected AccountReportPermissions $reportPermissions = new AccountReportPermissions(),
        protected AccountFeatures $features = new AccountFeatures(),
        protected bool $apiTokensEnabled = false,
        protected ?string $accountRef = null,
    ) {
        $this->events = $events;
    }

    public function id(): AccountId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isRemoved(): bool
    {
        return $this->removed;
    }

    public function allowsApiTokens(): bool
    {
        return $this->apiTokensEnabled;
    }

    public function registeredAt(): \DateTimeImmutable
    {
        return $this->registeredAt;
    }

    public function removedAt(): ?\DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function emissionFactorGroupId(): ?EmissionFactorGroupId
    {
        return $this->emissionFactorGroupId;
    }

    public function type(): AccountType
    {
        return $this->type;
    }

    public function isConsultant(): bool
    {
        return AccountType::Consultant === $this->type;
    }

    public function consultantAccountId(): ?AccountId
    {
        return $this->consultantAccountId;
    }

    public function accountRef(): ?string
    {
        return $this->accountRef;
    }

    public function isDistributor(): bool
    {
        return AccountType::Distributor === $this->type;
    }

    public function reportPermissions(): AccountReportPermissions
    {
        return $this->reportPermissions;
    }

    public function features(): AccountFeatures
    {
        return $this->features;
    }

    public function register(string $name, bool $active, ?EmissionFactorGroupId $emissionFactorGroupId = null, AccountType $type = AccountType::Standard): void
    {
        $this->recordApplyAndPublish(
            new AccountRegistered(
                accountId: $this->id(),
                name: $name,
                active: $active,
                emissionFactorGroupId: $emissionFactorGroupId,
                consultant: AccountType::Consultant === $type,
                distributor: AccountType::Distributor === $type,
                type: $type,
            ),
        );
    }

    public function changeName(string $name): void
    {
        $this->recordApplyAndPublish(
            new AccountNameChanged(
                accountId: $this->id(),
                name: $name,
            ),
        );
    }

    public function changeStatus(bool $active): void
    {
        $this->recordApplyAndPublish(
            new AccountStatusChanged(
                accountId: $this->id(),
                active: $active,
            ),
        );
    }

    public function changeEmissionFactorGroup(EmissionFactorGroupId $emissionFactorGroupId): void
    {
        $this->recordApplyAndPublish(
            new AccountEmissionFactorGroupChanged(
                accountId: $this->id(),
                emissionFactorGroupId: $emissionFactorGroupId,
            ),
        );
    }

    public function changeConsultantStatus(bool $consultant): void
    {
        $target = $this->type->withFlag('consultant', $consultant);

        if ($target === $this->type) {
            return;
        }

        if ($consultant && $this->consultantAccountId instanceof AccountId) {
            throw new ConsultantCannotHaveConsultantException($this->id());
        }

        $this->recordApplyAndPublish(
            new AccountConsultantStatusChanged(
                accountId: $this->id(),
                consultant: $consultant,
                type: $target,
            ),
        );
    }

    public function changeDistributorStatus(bool $distributor): void
    {
        $target = $this->type->withFlag('distributor', $distributor);

        if ($target === $this->type) {
            return;
        }

        $this->recordApplyAndPublish(
            new AccountDistributorStatusChanged(
                accountId: $this->id(),
                distributor: $distributor,
                type: $target,
            ),
        );
    }

    public function changeType(AccountType $type): void
    {
        if ($type === $this->type) {
            return;
        }

        if (AccountType::Consultant === $type && $this->consultantAccountId instanceof AccountId) {
            throw new ConsultantCannotHaveConsultantException($this->id());
        }

        match ($this->type) {
            AccountType::Consultant => $this->changeConsultantStatus(false),
            AccountType::Distributor => $this->changeDistributorStatus(false),
            AccountType::Standard => null,
        };

        match ($type) {
            AccountType::Consultant => $this->changeConsultantStatus(true),
            AccountType::Distributor => $this->changeDistributorStatus(true),
            AccountType::Standard => null,
        };
    }

    public function changeConsultant(?AccountId $consultantAccountId): void
    {
        if ($consultantAccountId instanceof AccountId && $this->isConsultant()) {
            throw new ConsultantCannotHaveConsultantException($this->id());
        }

        $this->recordApplyAndPublish(
            new AccountConsultantChanged(
                accountId: $this->id(),
                consultantAccountId: $consultantAccountId,
            ),
        );
    }

    public function changeReportPermissions(AccountReportPermissions $permissions): void
    {
        if ($permissions->equals($this->reportPermissions)) {
            return;
        }

        $this->recordApplyAndPublish(
            new AccountReportPermissionsChanged(
                accountId: $this->id(),
                canEditTexts: $permissions->canEditTexts(),
                autoReview: $permissions->autoReview(),
            ),
        );
    }

    public function changeFeatures(AccountFeatures $features): void
    {
        if ($features->equals($this->features)) {
            return;
        }

        $this->recordApplyAndPublish(
            new AccountFeaturesChanged(
                accountId: $this->id(),
                accountTripCalculator: $features->accountTripCalculator(),
                propertyTripCalculators: $features->propertyTripCalculators(),
                events: $features->events(),
                compensation: $features->compensation(),
                organizationalCarbonFootprint: $features->organizationalCarbonFootprint(),
                contests: $features->contests(),
            ),
        );
    }

    public function changeApiTokensPermission(bool $enabled): void
    {
        $this->recordApplyAndPublish(
            new AccountApiTokensPermissionChanged(
                accountId: $this->id(),
                enabled: $enabled,
            ),
        );
    }

    public function remove(): void
    {
        $this->recordApplyAndPublish(
            new AccountRemoved(
                accountId: $this->id(),
            ),
        );
    }

    public function linkReference(string $accountRef): void
    {
        if ('' === trim($accountRef)) {
            throw new \InvalidArgumentException('The account reference cannot be empty');
        }

        if ($accountRef === $this->accountRef) {
            return;
        }

        if (null !== $this->accountRef) {
            throw AccountAlreadyLinkedException::toAnotherReference($this->id(), $this->accountRef, $accountRef);
        }

        $this->recordApplyAndPublish(
            new AccountReferenceLinked(
                accountId: $this->id(),
                accountRef: $accountRef,
            ),
        );
    }

    public function restore(): void
    {
        if (!$this->removed) {
            return;
        }

        $this->recordApplyAndPublish(
            new AccountRestored(
                accountId: $this->id(),
            ),
        );
    }

    public function applyAccountRegistered(AccountRegistered $event): void
    {
        $this->name = $event->name();
        $this->active = $event->active();
        $this->emissionFactorGroupId = $event->emissionFactorGroupId();
        $this->type = $event->type();

        $this->registeredAt = $event->occurredOn();
    }

    public function applyAccountNameChanged(AccountNameChanged $event): void
    {
        $this->name = $event->name();
    }

    public function applyAccountStatusChanged(AccountStatusChanged $event): void
    {
        $this->active = $event->active();
    }

    public function applyAccountEmissionFactorGroupChanged(AccountEmissionFactorGroupChanged $event): void
    {
        $this->emissionFactorGroupId = $event->emissionFactorGroupId();
    }

    public function applyAccountConsultantStatusChanged(AccountConsultantStatusChanged $event): void
    {
        $this->type = $event->type();
    }

    public function applyAccountDistributorStatusChanged(AccountDistributorStatusChanged $event): void
    {
        $this->type = $event->type();
    }

    public function applyAccountConsultantChanged(AccountConsultantChanged $event): void
    {
        $this->consultantAccountId = $event->consultantAccountId();
    }

    public function applyAccountReportPermissionsChanged(AccountReportPermissionsChanged $event): void
    {
        $this->reportPermissions = new AccountReportPermissions($event->canEditTexts(), $event->autoReview());
    }

    public function applyAccountFeaturesChanged(AccountFeaturesChanged $event): void
    {
        $this->features = new AccountFeatures(
            $event->accountTripCalculator(),
            $event->propertyTripCalculators(),
            $event->events(),
            $event->compensation(),
            $event->organizationalCarbonFootprint(),
            $event->contests(),
        );
    }

    public function applyAccountApiTokensPermissionChanged(AccountApiTokensPermissionChanged $event): void
    {
        $this->apiTokensEnabled = $event->enabled();
    }

    public function applyAccountRemoved(AccountRemoved $event): void
    {
        $this->removed = true;
        $this->removedAt = new \DateTimeImmutable('NOW');
    }

    public function applyAccountReferenceLinked(AccountReferenceLinked $event): void
    {
        $this->accountRef = $event->accountRef();
    }

    public function applyAccountRestored(AccountRestored $event): void
    {
        $this->removed = false;
        $this->removedAt = null;
    }

    public function __toString(): string
    {
        return $this->name();
    }
}
