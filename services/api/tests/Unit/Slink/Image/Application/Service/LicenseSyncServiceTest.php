<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\LicenseSyncService;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\MemoryProvider;

final class LicenseSyncServiceTest extends TestCase {
    private ImageRepositoryInterface&MockObject $imageRepository;
    private ImageStoreRepositoryInterface&MockObject $imageStore;

    protected function setUp(): void {
        $this->imageRepository = $this->createMock(ImageRepositoryInterface::class);
        $this->imageStore = $this->createMock(ImageStoreRepositoryInterface::class);
    }

    private function service(bool $licensing): LicenseSyncService {
        return new LicenseSyncService(
            $this->imageRepository,
            $this->imageStore,
            new MemoryProvider(['image.enableLicensing' => $licensing]),
        );
    }

    #[Test]
    public function itSyncsLicenseToAllUserImages(): void {
        $userId = ID::generate();
        $license = License::CC_BY;
        
        $imageView1 = $this->createStub(ImageView::class);
        $imageView1->method('getUuid')->willReturn(ID::generate()->toString());
        $imageView2 = $this->createStub(ImageView::class);
        $imageView2->method('getUuid')->willReturn(ID::generate()->toString());
        
        $this->imageRepository->expects($this->once())
            ->method('findByUserId')
            ->with($userId)
            ->willReturn([$imageView1, $imageView2]);
        
        $image1 = $this->createMock(Image::class);
        $image1->expects($this->once())
            ->method('updateLicense')
            ->with($license);
        
        $image2 = $this->createMock(Image::class);
        $image2->expects($this->once())
            ->method('updateLicense')
            ->with($license);
        
        $this->imageStore->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls($image1, $image2);
        
        $this->imageStore->expects($this->exactly(2))
            ->method('store');
        
        $this->service(true)->syncLicenseForUser($userId, $license);
    }

    #[Test]
    public function itDoesNothingWhenLicensingIsDisabled(): void {
        $userId = ID::generate();
        $license = License::CC0;
        
        $this->imageRepository->expects($this->never())
            ->method('findByUserId');
        
        $this->imageStore->expects($this->never())
            ->method('get');
        
        $this->service(false)->syncLicenseForUser($userId, $license);
    }
}
