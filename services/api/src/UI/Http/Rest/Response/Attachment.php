<?php

declare(strict_types=1);

namespace UI\Http\Rest\Response;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\String\Slugger\AsciiSlugger;

final readonly class Attachment {
  private const string DEFAULT_NAME = 'download';

  public function __construct(private string $name, private string $extension) {
  }

  public function disposition(): string {
    $name = str_replace(['/', '\\'], '-', $this->name);
    $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '');
    $name = $name !== '' ? $name : self::DEFAULT_NAME;
    $fallback = trim((new AsciiSlugger())->slug($name, ' ')->toString());
    $fallback = $fallback !== '' ? $fallback : self::DEFAULT_NAME;

    return HeaderUtils::makeDisposition(
      HeaderUtils::DISPOSITION_ATTACHMENT,
      $name . '.' . $this->extension,
      $fallback . '.' . $this->extension,
    );
  }
}
