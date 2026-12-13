import { useEffect, useMemo, useRef, useState } from "react";
import type { ChangeEvent, KeyboardEvent } from "react";

export type ViolationTypeOption = {
  id: number;
  category: string | null;
  name: string;
};

type ViolationTypeSelectProps = {
  id: string;
  options: ViolationTypeOption[];
  value: string;
  onChange: (value: string) => void;
  disabled?: boolean;
  placeholder?: string;
};

function categoryClasses(category: string | null): string {
  switch (category?.toLowerCase()) {
    case "first level":
      return "bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300";
    case "second level":
      return "bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300";
    case "third level":
      return "bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300";
    case "bullying":
      return "bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-300";
    case "school policy":
      return "bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300";
    case "major":
      return "bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300";
    case "minor":
      return "bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300";
    default:
      return "bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-300";
  }
}

function shouldShowCategory(option: ViolationTypeOption): boolean {
  return Boolean(
    option.category &&
      option.name.trim().toLowerCase() !== "others",
  );
}

export default function ViolationTypeSelect({
  id,
  options,
  value,
  onChange,
  disabled = false,
  placeholder = "Select violation type",
}: ViolationTypeSelectProps) {
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(0);
  const [query, setQuery] = useState("");
  const rootRef = useRef<HTMLDivElement | null>(null);
  const activeOptionRef = useRef<HTMLDivElement | null>(null);
  const selectedOption = options.find(
    (option) => String(option.id) === value,
  );
  const filteredOptions = useMemo(() => {
    const search = query.trim().toLowerCase();
    return search
      ? options.filter((option) =>
          `${option.name} ${option.category ?? ""}`
            .toLowerCase()
            .includes(search),
        )
      : options;
  }, [options, query]);

  useEffect(() => {
    if (!open) {
      return;
    }

    const handlePointerDown = (event: PointerEvent) => {
      if (
        event.target instanceof Node &&
        !rootRef.current?.contains(event.target)
      ) {
        setOpen(false);
        setQuery("");
      }
    };

    document.addEventListener("pointerdown", handlePointerDown);
    return () => {
      document.removeEventListener("pointerdown", handlePointerDown);
    };
  }, [open]);

  useEffect(() => {
    activeOptionRef.current?.scrollIntoView({ block: "nearest" });
  }, [activeIndex, open]);

  const openOptions = () => {
    setQuery("");
    setOpen(true);
    setActiveIndex(
      selectedOption
        ? Math.max(
            options.findIndex((option) => option.id === selectedOption.id),
            0,
          )
        : 0,
    );
  };

  const chooseOption = (option: ViolationTypeOption) => {
    onChange(String(option.id));
    setOpen(false);
    setQuery("");
  };

  const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === "Escape") {
      setOpen(false);
      setQuery("");
      return;
    }

    if (
      event.key === "ArrowDown" ||
      event.key === "ArrowUp"
    ) {
      event.preventDefault();

      if (!open) {
        openOptions();
        return;
      }

      if (filteredOptions.length === 0) {
        return;
      }

      const direction = event.key === "ArrowDown" ? 1 : -1;
      setActiveIndex((index) =>
        (index + direction + filteredOptions.length) % filteredOptions.length,
      );
      return;
    }

    if (event.key === "Enter") {
      event.preventDefault();

      if (!open) {
        openOptions();
        return;
      }

      const option = filteredOptions[activeIndex];
      if (option) {
        chooseOption(option);
      }
    }
  };

  const handleSearch = (event: ChangeEvent<HTMLInputElement>) => {
    setQuery(event.target.value);
    setOpen(true);
    setActiveIndex(0);
  };

  return (
    <div ref={rootRef} className="relative w-full">
      <input
        id={id}
        type="text"
        role="combobox"
        autoComplete="off"
        spellCheck={false}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={`${id}-options`}
        aria-activedescendant={
          open && filteredOptions[activeIndex]
            ? `${id}-option-${filteredOptions[activeIndex].id}`
            : undefined
        }
        aria-required="true"
        disabled={disabled}
        value={open ? query : selectedOption?.name ?? ""}
        onChange={handleSearch}
        onFocus={() => {
          if (!open) {
            openOptions();
          }
        }}
        onBlur={(event) => {
          const nextTarget = event.relatedTarget;
          if (
            !(nextTarget instanceof Node) ||
            !rootRef.current?.contains(nextTarget)
          ) {
            setOpen(false);
            setQuery("");
          }
        }}
        onKeyDown={handleKeyDown}
        placeholder={placeholder}
        className="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-4 py-3 pr-36 text-sm text-gray-700 outline-none transition placeholder:text-gray-500 focus:border-red-600 focus:ring-2 focus:ring-red-100 disabled:cursor-not-allowed disabled:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:placeholder:text-gray-400 dark:disabled:bg-gray-900"
      />
      {!open && selectedOption && shouldShowCategory(selectedOption) && (
        <span
          className={`pointer-events-none absolute right-9 top-1/2 -translate-y-1/2 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide ${categoryClasses(selectedOption.category)}`}
        >
          {selectedOption.category}
        </span>
      )}
      <svg
        aria-hidden="true"
        className={`pointer-events-none absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400 transition-transform ${open ? "rotate-180" : ""}`}
        viewBox="0 0 20 20"
        fill="none"
      >
        <path
          d="m5 7.5 5 5 5-5"
          stroke="currentColor"
          strokeWidth="1.7"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </svg>

      {open && (
        <div
          id={`${id}-options`}
          role="listbox"
          aria-labelledby={id}
          className="absolute z-30 mt-2 max-h-64 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white p-1.5 shadow-xl dark:border-gray-700 dark:bg-gray-900"
        >
          {filteredOptions.length > 0 ? (
            filteredOptions.map((option, index) => {
              const selected = String(option.id) === value;

              return (
                <div
                  key={option.id}
                  ref={index === activeIndex ? activeOptionRef : undefined}
                  id={`${id}-option-${option.id}`}
                  role="option"
                  aria-selected={selected}
                  onMouseDown={(event) => event.preventDefault()}
                  onMouseEnter={() => setActiveIndex(index)}
                  onClick={() => chooseOption(option)}
                  className={`flex min-h-11 w-full cursor-pointer flex-col items-start justify-center gap-1 rounded-lg px-3 py-2 text-left text-sm transition sm:flex-row sm:items-center sm:justify-between sm:gap-3 ${
                    index === activeIndex
                      ? "bg-violet-50 dark:bg-violet-950/40"
                      : "hover:bg-gray-50 dark:hover:bg-gray-800"
                  } ${selected ? "font-semibold text-gray-900 dark:text-white" : "text-gray-700 dark:text-gray-200"}`}
                >
                  <span className="min-w-0 break-words">{option.name}</span>
                  {shouldShowCategory(option) && (
                    <span
                      className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide ${categoryClasses(option.category)}`}
                    >
                      {option.category}
                    </span>
                  )}
                </div>
              );
            })
          ) : (
            <p className="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
              No matching violation types.
            </p>
          )}
        </div>
      )}
    </div>
  );
}
