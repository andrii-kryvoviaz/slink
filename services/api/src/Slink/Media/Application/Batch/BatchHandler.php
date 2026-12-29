<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceCollectionInterface;

final readonly class BatchHandler implements CommandHandlerInterface {
  /**
   * @param ServiceCollectionInterface<BatchOperationInterface<BatchCommandInterface>> $operations
   */
  public function __construct(
    private BatchProcessor $batch,
    #[AutowireLocator(BatchOperationInterface::class)]
    private ServiceCollectionInterface $operations,
  ) {
  }

  public function __invoke(BatchCommandInterface $command): Outcome {
    return $this->batch->process($command, $this->operations->get($command::class));
  }
}
