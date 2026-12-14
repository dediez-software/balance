<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeFilter;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class SignatureEnvelopeRepositoryTest extends KernelTestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testAddAndRecoverKeepingSignersAndEvidencesInOrder(): void
    {
        $repository = $this->createSUT();
        $envelope = SignatureEnvelopeMother::withFirstSigned(3);

        $this->assertNull($repository->find($envelope->id()));

        $repository->add($envelope);
        $this->refresh();

        $recovered = $repository->find($envelope->id());

        $this->assertNotNull($recovered);
        $this->assertEquals($envelope->id(), $recovered->id());
        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $recovered->status());
        $this->assertSame([1, 2, 3], array_map(static fn($signer): int => $signer->position(), $recovered->signers()));
        $this->assertSame(['Signer 1', 'Signer 2', 'Signer 3'], array_map(static fn($signer): string => $signer->signer()->name(), $recovered->signers()));
        $this->assertSame(
            [EnvelopeEvidenceType::Registered, EnvelopeEvidenceType::LinkSent, EnvelopeEvidenceType::Signed, EnvelopeEvidenceType::LinkSent],
            array_map(static fn($evidence): EnvelopeEvidenceType => $evidence->type(), $recovered->evidences()),
        );
        $this->assertSame([1 => true], $recovered->verifySeals(SignatureEnvelopeMother::APP_SECRET));
        $this->assertSame(SignatureEnvelopeMother::acceptanceText()->text(), $recovered->signerAt(1)?->acceptanceText());
        $this->assertSame(SignatureEnvelopeMother::acceptanceText()->locale(), $recovered->signerAt(1)->acceptanceLocale());
        $this->assertNull($recovered->signerAt(2)?->acceptanceText());
        $this->assertNull($recovered->signerAt(2)?->acceptanceLocale());
    }

    public function testFindByTokenOfTheSecondTurn(): void
    {
        $repository = $this->createSUT();
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);
        $repository->add($envelope);
        $repository->add(SignatureEnvelopeMother::registered(2));
        $this->refresh();

        $found = $repository->findByToken(Token::hashFor(SignatureEnvelopeMother::tokenFor($envelope), SignatureEnvelopeMother::APP_SECRET));

        $this->assertNotNull($found);
        $this->assertEquals($envelope->id(), $found->id());
        $this->assertNull($repository->findByToken('nonexistent-hash'));
    }

    public function testFindByDownloadToken(): void
    {
        $repository = $this->createSUT();
        $envelope = SignatureEnvelopeMother::completed(2);
        $repository->add($envelope);
        $this->refresh();

        $found = $repository->findByDownloadToken(Token::hashFor(SignatureEnvelopeMother::downloadTokenFor($envelope, 2), SignatureEnvelopeMother::APP_SECRET));

        $this->assertNotNull($found);
        $this->assertEquals($envelope->id(), $found->id());
        $this->assertNull($repository->findByDownloadToken('nonexistent-hash'));
    }

    public function testFindByFilterByAccountAndStatus(): void
    {
        $repository = $this->createSUT();
        $repository->add(SignatureEnvelopeMother::random());
        $repository->add(SignatureEnvelopeMother::random());
        $repository->add(SignatureEnvelopeMother::fromIdAccountAndSigners((string) SignatureEnvelopeId::generate(), 'specific-account', 2));
        $repository->add(SignatureEnvelopeMother::withFirstSigned(2));
        $this->refresh();

        $this->assertCount(4, $repository->findByFilter(new SignatureEnvelopeFilter()));
        $this->assertCount(1, $repository->findByFilter(new SignatureEnvelopeFilter(accountId: new AccountId('specific-account'))));

        $partiallySigned = $repository->findByFilter(new SignatureEnvelopeFilter(status: SignatureEnvelopeStatus::PartiallySigned));
        $this->assertCount(1, $partiallySigned);
        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $partiallySigned[0]->status());
    }

    public function testPagination(): void
    {
        $repository = $this->createSUT();

        for ($i = 0; $i < 4; ++$i) {
            $repository->add(SignatureEnvelopeMother::random());
        }

        $filter = new SignatureEnvelopeFilter(limit: 3);

        $this->assertCount(3, $repository->findByFilter($filter));
        $this->assertSame(4, $repository->totalResultsByFilter($filter));

        $filter->page = 1;

        $this->assertCount(1, $repository->findByFilter($filter));
        $this->assertCount(4, $repository->findByFilter(new SignatureEnvelopeFilter(limit: 0)));
    }

    public function testFindExpiredReturnsOnlyActiveEnvelopesPastTheirDate(): void
    {
        $repository = $this->createSUT();
        $pending = SignatureEnvelopeMother::registered(1);
        $partiallySigned = SignatureEnvelopeMother::withFirstSigned(2);
        $signed = SignatureEnvelopeMother::completed(1);
        $cancelled = SignatureEnvelopeMother::registered(1);
        $cancelled->cancel(UserId::generate());

        foreach ([$pending, $partiallySigned, $signed, $cancelled] as $envelope) {
            $repository->add($envelope);
        }

        $this->refresh();

        $this->assertCount(0, $repository->findExpired(new \DateTimeImmutable('NOW')));

        $expired = $repository->findExpired(new \DateTimeImmutable('+15 days'));
        $ids = array_map(static fn($envelope): string => (string) $envelope->id(), $expired);
        sort($ids);
        $expected = [(string) $pending->id(), (string) $partiallySigned->id()];
        sort($expected);

        $this->assertSame($expected, $ids);
    }

    protected function refresh(): void {}

    abstract protected function createSUT(): SignatureEnvelopeRepository;
}
