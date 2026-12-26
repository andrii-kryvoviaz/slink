<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slink\Image\Infrastructure\Service\Filter\CoolRecipe;
use Slink\Image\Infrastructure\Service\Filter\DramaticRecipe;
use Slink\Image\Infrastructure\Service\Filter\FadeRecipe;
use Slink\Image\Infrastructure\Service\Filter\NoirRecipe;
use Slink\Image\Infrastructure\Service\Filter\SepiaRecipe;
use Slink\Image\Infrastructure\Service\Filter\VipsFilterRecipeRegistry;
use Slink\Image\Infrastructure\Service\Filter\VividRecipe;
use Slink\Image\Infrastructure\Service\Filter\WarmRecipe;
use Slink\Image\Infrastructure\Service\Metadata\AvifScrubber;
use Slink\Image\Infrastructure\Service\Metadata\MetadataScrubberRegistry;
use Slink\Image\Infrastructure\Service\Metadata\PngScrubber;
use Slink\Image\Infrastructure\Service\Metadata\WebpScrubber;
use Slink\Image\Infrastructure\Service\Operation\CoverApplier;
use Slink\Image\Infrastructure\Service\Operation\FilterApplier;
use Slink\Image\Infrastructure\Service\Operation\FitApplier;
use Slink\Image\Infrastructure\Service\Operation\VipsOperationApplierRegistry;
use Slink\Image\Infrastructure\Service\VipsFormatAdapter;
use Slink\Image\Infrastructure\Service\VipsImageProcessor;

trait WiresVipsProcessor {
  private function createVipsProcessor(LoggerInterface $logger = new NullLogger()): VipsImageProcessor {
    $recipeRegistry = new VipsFilterRecipeRegistry([
      new SepiaRecipe(),
      new WarmRecipe(),
      new CoolRecipe(),
      new VividRecipe(),
      new DramaticRecipe(),
      new NoirRecipe(),
      new FadeRecipe(),
    ]);

    $filterApplier = new FilterApplier($recipeRegistry);

    $applierRegistry = new VipsOperationApplierRegistry([
      new FitApplier(),
      new CoverApplier(),
      $filterApplier,
    ]);

    $scrubberRegistry = new MetadataScrubberRegistry([
      new PngScrubber(),
      new WebpScrubber(),
      new AvifScrubber(),
    ]);

    return new VipsImageProcessor(new VipsFormatAdapter(), $applierRegistry, $scrubberRegistry, $logger);
  }
}
