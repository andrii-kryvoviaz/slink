<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service;

use enshrined\svgSanitize\Sanitizer;
use Slink\Image\Domain\Exception\UnsanitizableImageException;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Symfony\Component\HttpFoundation\File\File;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ImageSanitizerInterface::class)]
final class SvgSanitizer implements ImageSanitizerInterface {
    private readonly Sanitizer $baseSanitizer;
    
    public function __construct() {
        $this->baseSanitizer = new Sanitizer();
        $this->configureSanitizer();
    }
    
    public function sanitize(string $svgContent): string {
        $sanitizedContent = $this->baseSanitizer->sanitize($svgContent);
        
        if ($sanitizedContent === false) {
            throw new UnsanitizableImageException();
        }
        
        return $sanitizedContent;
    }
    
    public function sanitizeFile(File $file): File {
        if (!$file->isReadable()) {
            throw new RuntimeException('SVG file is not readable');
        }
        
        $content = file_get_contents($file->getPathname());
        if ($content === false) {
            throw new RuntimeException('Failed to read SVG file');
        }
        
        $sanitizedContent = $this->sanitize($content);
        
        if (file_put_contents($file->getPathname(), $sanitizedContent) === false) {
            throw new RuntimeException('Failed to write sanitized SVG content');
        }
        
        return $file;
    }
    
    public function requiresSanitization(?string $mimeType): bool {
        return $mimeType === 'image/svg+xml' || $mimeType === 'image/svg';
    }
    
    private function configureSanitizer(): void {
        $this->baseSanitizer->removeRemoteReferences(true);
        $this->baseSanitizer->minify(true);
    }
}
