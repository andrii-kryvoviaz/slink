import { browser } from '$app/env';

interface CookieProvider {
  get: (key: string, defaultValue?: string) => string;
  set: (key: string, value: string, ttl?: number) => void | Promise<void>;
  remove: (key: string) => void;
}

class BrowserCookieProvider implements CookieProvider {
  constructor(private requireSsl: boolean = false) {}

  get(key: string, defaultValue: string = ''): string {
    const match = document.cookie.match(new RegExp('(^| )' + key + '=([^;]+)'));

    if (!match) {
      return defaultValue;
    }

    try {
      return decodeURIComponent(match[2]);
    } catch {
      return match[2];
    }
  }

  async set(key: string, value: string, ttl?: number): Promise<void> {
    const secureFlag = this.requireSsl ? ';Secure' : '';
    const encodedValue = encodeURIComponent(value);

    if (!ttl) {
      document.cookie = `${key}=${encodedValue};path=/${secureFlag};SameSite=Strict`;
      return;
    }

    const date = new Date();
    date.setTime(date.getTime() + ttl * 1000);
    document.cookie = `${key}=${encodedValue};expires=${date.toUTCString()};path=/${secureFlag};SameSite=Strict`;
  }

  remove(key: string): void {
    document.cookie = `${key}=;expires=Thu, 01 Jan 1970 00:00:00 GMT;`;
  }
}

class Cookie {
  private _provider: CookieProvider;

  constructor(requireSsl: boolean = false) {
    this._provider = new BrowserCookieProvider(requireSsl);
  }

  private _warningMessage() {
    console.warn(
      `You are currently running in a server environment. Use SvelteKit's cookies to manage cookies on the server.`,
    );
  }

  get(key: string, defaultValue?: string): string | undefined {
    if (!browser) {
      return defaultValue;
    }

    return this._provider.get(key, defaultValue);
  }

  async set(key: string, value: string, ttl?: number): Promise<void> {
    if (!browser) {
      this._warningMessage();
      return;
    }

    await this._provider.set(key, value, ttl);
  }

  remove(key: string): void {
    if (!browser) {
      this._warningMessage();
      return;
    }

    this._provider.remove(key);
  }
}

export const cookie = new Cookie();
