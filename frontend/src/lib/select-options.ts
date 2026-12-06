export const NEW_OPTION_VALUE = "__new__";

export interface OptionItem {
  slug: string;
  label: string;
}

export function matchOptionOrNew(
  options: OptionItem[],
  label: string,
): { mode: string; customValue: string } {
  const match = options.find((o) => o.label.toLowerCase() === label.toLowerCase());
  return match
    ? { mode: match.slug, customValue: "" }
    : { mode: NEW_OPTION_VALUE, customValue: label };
}
