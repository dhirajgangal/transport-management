import type { ClassifiedError } from '@/api/errors';

/**
 * The one line above the Save button. A refused field is named with its reason; once every refused
 * field has been changed the line goes away. Other failures keep their own message.
 */
export function problemText(
  failure: Pick<ClassifiedError, 'message' | 'fieldErrors'>,
  labels: Record<string, string>,
  fieldError?: (name: string) => string | undefined,
): string {
  const refused = Object.keys(failure.fieldErrors ?? {});
  if (refused.length === 0) return failure.message;
  // The order the form shows its fields comes first; a field the form does not have is still said.
  const names = [...Object.keys(labels).filter((name) => refused.includes(name)), ...refused.filter((name) => !(name in labels))];
  for (const name of names) {
    const text = fieldError && name in labels ? fieldError(name) : failure.fieldErrors[name]?.[0];
    if (text) return labels[name] ? `${labels[name]}: ${text}` : text;
  }
  return '';
}
