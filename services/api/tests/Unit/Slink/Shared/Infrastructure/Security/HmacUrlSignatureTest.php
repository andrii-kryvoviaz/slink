<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\Security;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Infrastructure\Security\HmacUrlSignature;

final class HmacUrlSignatureTest extends TestCase {
  private HmacUrlSignature $service;
  private string $secret = 'test-secret-key';

  protected function setUp(): void {
    $this->service = new HmacUrlSignature($this->secret);
  }

  #[Test]
  public function itVerifiesValidSignature(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload = [
      'width' => 800,
      'height' => 600,
      'crop' => true,
    ];

    $signature = $this->service->sign($scope, $payload);
    $isValid = $this->service->verify($scope, $payload, $signature);

    $this->assertTrue($isValid);
  }

  #[Test]
  public function itRejectsInvalidSignature(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload = [
      'width' => 800,
      'height' => 600,
      'crop' => true,
    ];

    $invalidSignature = 'invalid_signature_that_should_not_match';
    $isValid = $this->service->verify($scope, $payload, $invalidSignature);

    $this->assertFalse($isValid);
  }

  #[Test]
  public function itRejectsSignatureWithDifferentParameters(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload1 = [
      'width' => 800,
      'height' => 600,
      'crop' => true,
    ];
    $payload2 = [
      'width' => 400,
      'height' => 300,
      'crop' => true,
    ];

    $signature = $this->service->sign($scope, $payload1);
    $isValid = $this->service->verify($scope, $payload2, $signature);

    $this->assertFalse($isValid);
  }

  #[Test]
  public function itRejectsSignatureWithDifferentScope(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $differentScope = '87654321-4321-4321-4321-cba987654321';
    $payload = [
      'width' => 800,
      'height' => 600,
      'crop' => true,
    ];

    $signature = $this->service->sign($scope, $payload);
    $isValid = $this->service->verify($differentScope, $payload, $signature);

    $this->assertFalse($isValid);
  }

  #[Test]
  public function itDifferentiatesCropParameter(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payloadCrop = ['width' => 800, 'height' => 600, 'crop' => true];
    $payloadNoCrop = ['width' => 800, 'height' => 600];

    $signatureCrop = $this->service->sign($scope, $payloadCrop);
    $signatureNoCrop = $this->service->sign($scope, $payloadNoCrop);

    $this->assertNotEquals($signatureCrop, $signatureNoCrop);
    $this->assertFalse($this->service->verify($scope, $payloadNoCrop, $signatureCrop));
    $this->assertFalse($this->service->verify($scope, $payloadCrop, $signatureNoCrop));
  }

  #[Test]
  public function itProducesStableWireFormatForTransforms(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload = ['width' => 800, 'height' => 600, 'crop' => true];

    $signature = $this->service->sign($scope, $payload);

    $this->assertSame(
      '0cb51073e75b875d5bc0fa193a9c92552459cf535a8d865f1265bddb5f4dcdcf',
      $signature,
      'Backwards-compatibility vector. If this changes, every previously minted share URL with transforms breaks.',
    );
  }

  #[Test]
  public function itProducesStableWireFormatForCollectionScope(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload = ['collection' => 'col-abc'];

    $signature = $this->service->sign($scope, $payload);

    $this->assertSame(
      '4af2943877c4a37a1b6fcec14694f52fee4a4be1a901b08019dd620648b692b1',
      $signature,
      'Backwards-compatibility vector. If this changes, every previously minted collection share URL breaks.',
    );
  }

  #[Test]
  public function itSortsPayloadForConsistentSignatures(): void {
    $scope = '12345678-1234-1234-1234-123456789abc';
    $payload1 = ['width' => 800, 'height' => 600, 'crop' => true];
    $payload2 = ['crop' => true, 'height' => 600, 'width' => 800];

    $signature1 = $this->service->sign($scope, $payload1);
    $signature2 = $this->service->sign($scope, $payload2);

    $this->assertEquals($signature1, $signature2);
  }
}
