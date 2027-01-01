<?php

declare(strict_types=1);

namespace UI\Http\Rest\Request;

use Slink\Comment\Domain\ValueObject\CommentTopic;
use Slink\Feed\Domain\ValueObject\FeedTopic;
use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Video\Domain\ValueObject\PosterTopic;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class TopicValueResolver implements ValueResolverInterface {
  private const int LIMIT = 100;

  /** @var list<class-string<TopicInterface>> */
  private const array KINDS = [FeedTopic::class, CommentTopic::class, PosterTopic::class];

  /**
   * @return iterable<TopicInterface>
   */
  public function resolve(Request $request, ArgumentMetadata $argument): iterable {
    if ($argument->getType() !== TopicInterface::class) {
      return [];
    }

    $values = \array_values((array) ($request->query->all()[$argument->getName()] ?? []));

    if ($values === []) {
      throw new AccessDeniedException();
    }

    if (\count($values) > self::LIMIT) {
      throw new BadRequestHttpException(\sprintf('At most %d topics are allowed.', self::LIMIT));
    }

    return \array_map($this->parse(...), $values);
  }

  private function parse(mixed $value): TopicInterface {
    if (!\is_string($value)) {
      throw new BadRequestHttpException('A topic must be text.');
    }

    foreach (self::KINDS as $kind) {
      $topic = $kind::tryFrom($value);

      if ($topic !== null) {
        return $topic;
      }
    }

    throw new AccessDeniedException();
  }
}
