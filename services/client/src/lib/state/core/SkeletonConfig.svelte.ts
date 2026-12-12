export interface SkeletonConfig {
  enabled: boolean;
  minDisplayTime: number;
  showDelay: number;
  initiallyVisible: boolean;
}

export class SkeletonManager {
  private config: SkeletonConfig = {
    enabled: true,
    minDisplayTime: 400,
    showDelay: 100,
    initiallyVisible: true,
  };
  private timer?: ReturnType<typeof setTimeout>;
  private since = Date.now();
  isVisible = $state(true);

  configure(config: Partial<SkeletonConfig>) {
    this.config = { ...this.config, ...config };
    if (!this.config.enabled) this.reset(false);
  }

  cancel() {
    clearTimeout(this.timer);
  }

  reset(visible = this.config.initiallyVisible) {
    this.cancel();
    this.isVisible = visible && this.config.enabled;
    this.since = Date.now();
  }

  start() {
    if (!this.config.enabled || this.isVisible) return;
    this.timer = setTimeout(() => this.reset(true), this.config.showDelay);
  }

  finish() {
    this.cancel();
    if (!this.isVisible) return;
    const remaining = this.config.minDisplayTime - (Date.now() - this.since);
    if (remaining <= 0) this.reset(false);
    else this.timer = setTimeout(() => this.reset(false), remaining);
  }
}
