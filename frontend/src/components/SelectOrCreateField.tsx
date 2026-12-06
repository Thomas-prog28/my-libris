import { NEW_OPTION_VALUE, type OptionItem } from "../lib/select-options";

interface SelectOrCreateFieldProps {
  id: string;
  label: string;
  required?: boolean;
  options: OptionItem[];
  mode: string;
  onModeChange: (mode: string) => void;
  customValue: string;
  onCustomValueChange: (value: string) => void;
  newOptionLabel: string;
  customPlaceholder: string;
  emptyOptionLabel?: string;
  forceCustomWhenEmpty?: boolean;
}

const INPUT_CLASS =
  "h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none";

export function SelectOrCreateField({
  id,
  label,
  required = false,
  options,
  mode,
  onModeChange,
  customValue,
  onCustomValueChange,
  newOptionLabel,
  customPlaceholder,
  emptyOptionLabel,
  forceCustomWhenEmpty = false,
}: SelectOrCreateFieldProps) {
  const showCustomInput = mode === NEW_OPTION_VALUE || (forceCustomWhenEmpty && options.length === 0);

  return (
    <div className="min-w-0 max-w-full">
      <label htmlFor={id} className="mb-1 block text-xs font-medium">
        {label} {required && <span className="text-destructive">*</span>}
      </label>

      <select
        id={id}
        value={mode}
        onChange={(e) => onModeChange(e.target.value)}
        className={INPUT_CLASS}
      >
        {emptyOptionLabel && <option value="">{emptyOptionLabel}</option>}
        {options.map((opt) => (
          <option key={opt.slug} value={opt.slug}>
            {opt.label}
          </option>
        ))}
        <option value={NEW_OPTION_VALUE}>{newOptionLabel}</option>
      </select>

      {showCustomInput && (
        <input
          type="text"
          value={customValue}
          onChange={(e) => onCustomValueChange(e.target.value)}
          placeholder={customPlaceholder}
          className={`mt-2 ${INPUT_CLASS}`}
        />
      )}
    </div>
  );
}
