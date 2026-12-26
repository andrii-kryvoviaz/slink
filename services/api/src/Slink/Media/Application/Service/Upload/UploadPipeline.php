<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class UploadPipeline {
  /**
   * @param iterable<UploadStageInterface> $stages
   */
  public function __construct(
    #[AutowireIterator('slink.media.upload_stage')]
    private iterable $stages,
  ) {
  }

  public function run(UploadContext $context): UploadContext {
    foreach ($this->stages as $stage) {
      if (!$stage->appliesTo($context->type())) {
        continue;
      }

      $context = $stage->process($context);
    }

    return $context;
  }
}
