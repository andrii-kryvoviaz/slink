<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Http\RequestValueResolver;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Exception\UnsupportedFormatException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Constraints\GroupSequence;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class FileRequestValueResolver implements ValueResolverInterface, EventSubscriberInterface {
  public const string ALIASES = 'aliases';
  
  /**
   * @see \Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT
   * @see DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS
   */
  private const array CONTEXT_DENORMALIZE = [
    'disable_type_enforcement' => true,
    AbstractNormalizer::FILTER_BOOL => true,
    'collect_denormalization_errors' => true,
  ];
  
  /**
   * @see DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS
   */
  private const array CONTEXT_DESERIALIZE = [
    'collect_denormalization_errors' => true,
  ];
  
  /**
   * @param SerializerInterface&DenormalizerInterface $serializer
   * @param ValidatorInterface|null $validator
   */
  public function __construct(
    private readonly SerializerInterface&DenormalizerInterface $serializer,
    private readonly ?ValidatorInterface $validator = null,
  ) {
  }
  
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::CONTROLLER_ARGUMENTS => 'onKernelControllerArguments',
    ];
  }
  
  /**
   * @param Request $request
   * @param ArgumentMetadata $argument
   * @return iterable<MapRequestPayload>
   */
  public function resolve(Request $request, ArgumentMetadata $argument): iterable {
    $attribute = $argument->getAttributesOfType(MapRequestPayload::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;
    
    if (!$attribute) {
      return [];
    }
    
    if ($argument->isVariadic()) {
      throw new \LogicException(sprintf('Mapping variadic argument "$%s" is not supported.', $argument->getName()));
    }
    
    $attribute->metadata = $argument;
    
    return [$attribute];
  }
  
  /**
   * @param ControllerArgumentsEvent $event
   * @return void
   */
  public function onKernelControllerArguments(ControllerArgumentsEvent $event): void {
    $arguments = $event->getArguments();
    
    foreach ($arguments as $i => $argument) {
      if (!$argument instanceof MapRequestPayload) {
        continue;
      }
      
      $validationFailedCode = Response::HTTP_UNPROCESSABLE_ENTITY;
      
      $request = $event->getRequest();
      
      if (!$type = $argument->metadata->getType()) {
        throw new \LogicException(sprintf('Could not resolve the "$%s" controller argument: argument should be typed.', $argument->metadata->getName()));
      }
      
      if ($this->validator) {
        $typeErrors = [];
        try {
          $payload = $this->mapRequestPayload($request, $type, $argument);
        } catch (PartialDenormalizationException $e) {
          $payload = $e->getData();
          $typeErrors = $this->typeErrors($request, $type, $argument) ?: $e->getNotNormalizableValueErrors();
        }
        
        $violations = $this->typeViolations(array_filter($typeErrors, static fn ($e) => $e->getCurrentType() !== 'null'));
        
        if (null !== $payload && !\count($violations)) {
          $groups = $argument->validationGroups;

          if (null !== $groups && !\is_string($groups) && !\is_array($groups) && !$groups instanceof GroupSequence) {
            throw new \LogicException(sprintf('Validation groups of type "%s" are not supported by "%s".', get_debug_type($groups), self::class));
          }

          $violations->addAll($this->validator->validate($payload, null, $groups));
        }
        
        if (!\count($violations)) {
          $violations->addAll($this->typeViolations($typeErrors));
        }
        
        if (\count($violations)) {
          throw new HttpException($validationFailedCode, implode("\n", array_map(static fn ($e) => $e->getMessage(), iterator_to_array($violations))), new ValidationFailedException($payload, $violations));
        }
      } else {
        try {
          $payload = $this->mapRequestPayload($request, $type, $argument);
        } catch (PartialDenormalizationException $e) {
          throw new HttpException($validationFailedCode, implode("\n", array_map(static fn ($e) => $e->getMessage(), $e->getErrors())), $e);
        }
      }
      
      if (null === $payload) {
        $payload = match (true) {
          $argument->metadata->hasDefaultValue() => $argument->metadata->getDefaultValue(),
          $argument->metadata->isNullable() => null,
          default => throw new HttpException($validationFailedCode)
        };
      }
      
      $arguments[$i] = $payload;
    }
    
    $event->setArguments($arguments);
  }
  
  /**
   * @param Request $request
   * @param string $type
   * @param MapRequestPayload $attribute
   * @return list<NotNormalizableValueException>
   * @throws ExceptionInterface
   */
  private function typeErrors(Request $request, string $type, MapRequestPayload $attribute): array {
    try {
      $this->mapRequestPayload($request, $type, $attribute, ['disable_type_enforcement' => false]);
    } catch (PartialDenormalizationException $e) {
      return array_values($e->getNotNormalizableValueErrors());
    }
    
    return [];
  }
  
  /**
   * @param array<NotNormalizableValueException> $errors
   */
  private function typeViolations(array $errors): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    
    foreach ($errors as $error) {
      $message = sprintf('This value should be of type %s.', implode('|', $error->getExpectedTypes() ?? []));
      $violations->add(new ConstraintViolation($message, null, [], null, $error->getPath(), null));
    }
    
    return $violations;
  }
  
  /**
   * @param Request $request
   * @param string $type
   * @param MapRequestPayload $attribute
   * @param array<string, mixed> $context
   * @return object|null
   * @throws ExceptionInterface
   */
  private function mapRequestPayload(Request $request, string $type, MapRequestPayload $attribute, array $context = []): ?object {
    if (null === $format = $request->getContentTypeFormat()) {
      throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'Unsupported format.');
    }
    
    if ($attribute->acceptFormat && !\in_array($format, (array) $attribute->acceptFormat, true)) {
      throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, sprintf('Unsupported format, expects "%s", but "%s" given.', implode('", "', (array) $attribute->acceptFormat), $format));
    }
    
    if ($data = [...$request->request->all(), ...$this->files($request, $attribute->serializationContext[self::ALIASES] ?? [])]) {
      return $this->serializer->denormalize($data, $type, null, $context + $attribute->serializationContext + self::CONTEXT_DENORMALIZE);
    }
    
    if ('' === $data = $request->getContent()) {
      return null;
    }
    
    if ('form' === $format) {
      throw new HttpException(Response::HTTP_BAD_REQUEST, 'Request payload contains invalid "form" data.');
    }
    
    try {
      return $this->serializer->deserialize($data, $type, $format, self::CONTEXT_DESERIALIZE + $attribute->serializationContext);
    } catch (UnsupportedFormatException $e) {
      throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, sprintf('Unsupported format: "%s".', $format), $e);
    } catch (NotEncodableValueException $e) {
      throw new HttpException(Response::HTTP_BAD_REQUEST, sprintf('Request payload contains invalid "%s" data.', $format), $e);
    }
  }
  
  /**
   * @param Request $request
   * @param array<string, string> $aliases
   * @return array<string, mixed>
   */
  private function files(Request $request, array $aliases): array {
    $files = $request->files->all();
    
    foreach ($aliases as $field => $alias) {
      $files[$field] ??= $files[$alias] ?? null;
    }
    
    return $files;
  }
}
