import { AbstractResource } from '@slink/api/AbstractResource';
import type {
  UserListFilter,
  UserPreferencesPatch,
} from '@slink/api/Request/UserRequest';
import { login } from '@slink/api/Response/Auth/LoginResponse';
import { current } from '@slink/api/Response/User/AuthenticatedUser';
import { accountStatus } from '@slink/api/Response/User/CheckStatusResponse';
import { user } from '@slink/api/Response/User/SingleUserResponse';
import { users } from '@slink/api/Response/User/UserListingResponse';
import { preferences } from '@slink/api/Response/User/UserPreferencesResponse';

import { UserRole, UserStatus } from '@slink/lib/auth/Type/User';

export class UserResource extends AbstractResource {
  public checkStatus(userId: string) {
    return this.get(`/public/user/${userId}/status`, {
      response: accountStatus,
    });
  }

  public getCurrentUser(accessToken?: string) {
    const headers = accessToken
      ? { Authorization: `Bearer ${accessToken}` }
      : ({} as Record<string, string>);

    return this.get('/user', { response: current, headers });
  }

  public changePassword({
    old_password,
    password,
    confirm,
  }: {
    old_password: string;
    password: string;
    confirm: string;
  }) {
    return this.post('/user/change-password', {
      response: login,
      json: { old_password, password, confirm },
    });
  }

  public getUsers(
    page: number = 1,
    { limit = 10, orderBy = 'updatedAt', searchTerm = null }: UserListFilter,
  ) {
    const urlParams = new URLSearchParams();

    urlParams.append('limit', limit.toString());
    urlParams.append('orderBy', orderBy);

    if (searchTerm) {
      urlParams.append('search', searchTerm);
    }

    return this.get(`/users/${page}/?${urlParams.toString()}`, {
      response: users,
    });
  }

  public changeUserStatus(id: string, status: UserStatus) {
    return this.patch(`/user/status`, { response: user, json: { id, status } });
  }

  public async purgeUser(id: string): Promise<void> {
    await this.delete(`/user/${id}`);
  }

  public grantRole(id: string, role: UserRole) {
    return this.post(`/user/role`, { response: user, json: { id, role } });
  }

  public revokeRole(id: string, role: UserRole) {
    return this.delete(`/user/role`, { response: user, json: { id, role } });
  }

  public async updateProfile({ display_name }: { display_name: string }) {
    await this.patch('/user/profile', {
      json: { display_name },
    });
  }

  public getPreferences() {
    return this.get('/user/preferences', { response: preferences });
  }

  public async updatePreferences(
    preferences: UserPreferencesPatch,
  ): Promise<void> {
    await this.patch('/user/preferences', { json: preferences });
  }
}
