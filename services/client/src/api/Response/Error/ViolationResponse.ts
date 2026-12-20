import { z } from 'zod';

const violation = z.object({
  property: z.string(),
  message: z.string(),
  data: z.record(z.string(), z.unknown()).optional().catch(undefined),
});

const violations = z
  .array(violation.nullable().catch(null))
  .transform((items) => items.filter((item) => item !== null));

const text = z.string().optional().catch(undefined);
const detail = z.object({
  title: text,
  message: text,
  violations: violations.optional().catch([]),
});

export const failure = z
  .object({ error: detail })
  .transform(({ error }) => error)
  .catch({});

export type ViolationResponse = z.infer<typeof detail>;
export type Violation = z.infer<typeof violation>;
