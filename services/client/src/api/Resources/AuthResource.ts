import { AbstractResource } from '@slink/api/AbstractResource';
import { login } from '@slink/api/Response/Auth/LoginResponse';
import { signup } from '@slink/api/Response/Auth/SignupResponse';
import { headers } from '@slink/api/Response/ResponseWithHeaders';

const registration = signup.extend(headers.shape);

export class AuthResource extends AbstractResource {
  public signup(data: {
    email: string;
    username: string;
    password: string;
    confirm: string;
  }) {
    return this.post('/auth/signup', {
      response: registration,
      json: data,
      includeResponseHeaders: true,
    });
  }

  public login(username: string, password: string) {
    return this.post('/auth/login', {
      response: login,
      json: { username, password },
    });
  }

  public refresh(refreshToken: string) {
    return this.post('/auth/refresh', {
      response: login,
      json: { refresh_token: refreshToken },
    });
  }

  public async logout(refreshToken: string): Promise<void> {
    await this.post('/auth/logout', {
      json: { refresh_token: refreshToken },
    });
  }
}
