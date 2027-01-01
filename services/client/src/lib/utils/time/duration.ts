const secondsPerMinute = 60;
const secondsPerHour = 3600;

const pad = (value: number): string => String(value).padStart(2, '0');

export function formatDuration(seconds: number): string {
  const total = Math.floor(seconds);
  const hours = Math.floor(total / secondsPerHour);
  const minutes = Math.floor((total % secondsPerHour) / secondsPerMinute);
  const rest = total % secondsPerMinute;

  if (hours > 0) {
    return `${hours}:${pad(minutes)}:${pad(rest)}`;
  }

  return `${minutes}:${pad(rest)}`;
}
