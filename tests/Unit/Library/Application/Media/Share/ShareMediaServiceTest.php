<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Media\Share;

use App\Library\Application\Media\Share\ShareMediaRequest;
use App\Library\Application\Media\Share\ShareMediaService;
use App\Library\Domain\Model\Media\MediaId;
use App\Library\Domain\Model\Media\MediaNotFoundException;
use App\Library\Domain\Model\Media\MediaVisibility;
use App\Library\Domain\Model\Media\MediaVisibilityChanged;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemoryMediaRepository;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Library\Application\Media\MediaAuthorizerMother;
use App\Tests\Unit\Library\Domain\Model\Media\MediaMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class ShareMediaServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testUseCase(): void
    {
        $repository = new InMemoryMediaRepository();

        $user = UserMother::fromUsernameAndRole('user@dediez.software', Role::User);

        $media = MediaMother::fromNameAndUploader('logo.png', $user->id());

        $repository->add($media);

        $sut = $this->createSUT($repository);

        $result = $sut(
            new ShareMediaRequest($media->id(), MediaVisibility::System),
            $user,
        );

        $this->assertEquals(MediaVisibility::System, $result->visibility);

        $mediaPersisted = $repository->find($media->id());

        $this->assertNotNull($mediaPersisted);
        $this->assertTrue($mediaPersisted->isAccessibleOutsideAccount());

        $this->assertFalse($mediaPersisted->isShared());

        $this->assertTrue($this->spySubscriber->lastEvent() instanceof MediaVisibilityChanged);
    }

    public function testAFileAlreadyReachingAWiderAudienceIsLeftUntouched(): void
    {
        $repository = new InMemoryMediaRepository();

        $media = MediaMother::fromNameAndVisibility('terms.pdf', MediaVisibility::Public);

        $repository->add($media);

        $sut = $this->createSUT($repository);

        $result = $sut(
            new ShareMediaRequest($media->id(), MediaVisibility::System),
            UserMother::adminUser(),
        );

        $this->assertEquals(MediaVisibility::Public, $result->visibility);
        $this->assertFalse($this->spySubscriber->lastEvent() instanceof MediaVisibilityChanged);
    }

    public function testTheFilesOfAnotherAccountAreNotShared(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryMediaRepository();

        $media = MediaMother::fromNameAndAccount('foreign.png', AccountId::generate());

        $repository->add($media);

        $sut = $this->createSUT($repository);

        $sut(
            new ShareMediaRequest($media->id(), MediaVisibility::System),
            UserMother::fromUsernameAndRole('user@dediez.software', Role::User),
        );
    }

    public function testAUserWhoDidNotUploadTheFileCannotWidenItsVisibility(): void
    {
        $repository = new InMemoryMediaRepository();

        $media = MediaMother::fromNameAndUploader('logo.png', UserId::generate());

        $repository->add($media);

        try {
            $this->createSUT($repository)(
                new ShareMediaRequest($media->id(), MediaVisibility::System),
                UserMother::fromUsernameAndRole('user@dediez.software', Role::User),
            );
            $this->fail('UnauthorizedActionException was not thrown');
        } catch (UnauthorizedActionException) {
        }

        $this->assertEquals(MediaVisibility::Account, $repository->find($media->id())?->visibility());
    }

    public function testAnOwnerCanWidenTheVisibilityOfAFileOfTheAccount(): void
    {
        $repository = new InMemoryMediaRepository();

        $media = MediaMother::fromNameAndUploader('logo.png', UserId::generate());

        $repository->add($media);

        $result = $this->createSUT($repository)(
            new ShareMediaRequest($media->id(), MediaVisibility::System),
            UserMother::fromUsernameAndRole('owner@dediez.software', Role::Owner),
        );

        $this->assertEquals(MediaVisibility::System, $result->visibility);
    }

    public function testAUserCanPickAFileThatAlreadyHasTheRequestedVisibility(): void
    {
        $repository = new InMemoryMediaRepository();

        $media = MediaMother::fromNameAndVisibility('logo.png', MediaVisibility::System);

        $repository->add($media);

        $result = $this->createSUT($repository)(
            new ShareMediaRequest($media->id(), MediaVisibility::System),
            UserMother::fromUsernameAndRole('user@dediez.software', Role::User),
        );

        $this->assertEquals(MediaVisibility::System, $result->visibility);
        $this->assertFalse($this->spySubscriber->lastEvent() instanceof MediaVisibilityChanged);
    }

    public function testAnUnknownFileIsRejected(): void
    {
        $this->expectException(MediaNotFoundException::class);

        $sut = $this->createSUT(new InMemoryMediaRepository());

        $sut(new ShareMediaRequest(MediaId::generate(), MediaVisibility::System), UserMother::adminUser());
    }

    public function testIsHandle(): void
    {
        $sut = $this->createSUT(new InMemoryMediaRepository());

        $this->assertTrue($sut->isHandled(new ShareMediaRequest(MediaId::generate())));
    }

    private function createSUT(InMemoryMediaRepository $repository): ShareMediaService
    {
        return new ShareMediaService($repository, MediaAuthorizerMother::create());
    }
}
