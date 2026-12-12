import { HttpException } from '@slink/api/Exceptions/HttpException';
import type { Payload } from '@slink/api/Response/Error/Locked';

export class LockedException extends HttpException {
  public readonly requiresPassword: boolean;
  public readonly shareId: string | null;
  public readonly shortCode: string | null;

  constructor(payload: Payload = {}) {
    super('This resource is locked', 423);
    this.requiresPassword = payload.requiresPassword ?? true;
    this.shareId = payload.shareId ?? null;
    this.shortCode = payload.shortCode ?? null;
  }
}
