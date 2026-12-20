export interface ToggleGroupOption<T = string> {
  value: T;
  label?: string;
  icon?: string;
  disabled?: boolean;
}

export interface ToggleGroupProps<T = string> {
  value: T;
  options: ToggleGroupOption<T>[];
  onValueChange: (value: T) => void;
  size?: 'sm' | 'md' | 'lg';
  rounded?: 'none' | 'sm' | 'md' | 'lg' | 'xl' | 'full';
  variant?: 'muted' | 'primary';
  fill?: boolean;
  orientation?: 'horizontal' | 'vertical';
  className?: string;
  'aria-label'?: string;
  disabled?: boolean;
}
