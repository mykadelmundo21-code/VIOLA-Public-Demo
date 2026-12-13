import { useMemo, useState } from "react";

const DEFAULT_PAGE_SIZE = 10;

export default function usePagination<T>(
  items: T[],
  pageSize = DEFAULT_PAGE_SIZE,
) {
  const [pageState, setPageState] = useState({ items, page: 1 });
  const pageCount = Math.max(1, Math.ceil(items.length / pageSize));
  const page = pageState.items === items ? pageState.page : 1;
  const currentPage = Math.min(page, pageCount);

  const pageItems = useMemo(
    () => items.slice((currentPage - 1) * pageSize, currentPage * pageSize),
    [items, currentPage, pageSize],
  );

  return {
    pageItems,
    pagination: {
      page: currentPage,
      pageCount,
      totalItems: items.length,
      startItem: items.length === 0 ? 0 : (currentPage - 1) * pageSize + 1,
      endItem: Math.min(currentPage * pageSize, items.length),
      onPageChange: (nextPage: number) =>
        setPageState({
          items,
          page: Math.max(1, Math.min(nextPage, pageCount)),
        }),
    },
  };
}
