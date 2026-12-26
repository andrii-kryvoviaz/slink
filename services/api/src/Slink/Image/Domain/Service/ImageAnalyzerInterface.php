<?php

namespace Slink\Image\Domain\Service;


interface ImageAnalyzerInterface {
  /**
   * @param ?string $mimeType
   * @return bool
   */
  public function supportsResize(?string $mimeType): bool;
  
  /**
   * @param ?string $mimeType
   * @return bool
   */
  public function supportsExifProfile(?string $mimeType): bool;
  
  /**
   * @param ?string $mimeType
   * @return bool
   */
  public function isConversionRequired(?string $mimeType): bool;
  
  /**
   * @param ?string $mimeType
   * @return bool
   */
  public function requiresSanitization(?string $mimeType): bool;

  public function supportsFormatConversion(?string $mimeType): bool;

  public function supportsAnimation(?string $mimeType): bool;

  public function isAnimated(string $content): bool;
}