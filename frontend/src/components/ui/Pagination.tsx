import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react'
import { cn } from '@/lib/utils'

interface PaginationProps {
  page:     number
  lastPage: number
  total:    number
  perPage:  number
  onChange: (page: number) => void
}

export function Pagination({ page, lastPage, total, perPage, onChange }: PaginationProps) {
  const from = Math.min((page - 1) * perPage + 1, total)
  const to   = Math.min(page * perPage, total)

  if (lastPage <= 1) return null

  // Pages visibles autour de la page courante
  const pages: number[] = []
  const delta = 2
  for (let i = Math.max(1, page - delta); i <= Math.min(lastPage, page + delta); i++) {
    pages.push(i)
  }

  return (
    <div className="flex items-center justify-between px-1 py-2">
      <p className="text-xs text-gray-500">
        {from}–{to} sur <span className="font-medium text-gray-900">{total}</span>
      </p>

      <div className="flex items-center gap-1">
        {/* Première */}
        <button
          onClick={() => onChange(1)}
          disabled={page <= 1}
          className={pageBtn(page <= 1)}
          title="Première page"
        >
          <ChevronsLeft className="w-3.5 h-3.5" />
        </button>

        {/* Précédente */}
        <button
          onClick={() => onChange(page - 1)}
          disabled={page <= 1}
          className={pageBtn(page <= 1)}
        >
          <ChevronLeft className="w-3.5 h-3.5" />
        </button>

        {/* Pages numérotées */}
        {pages[0] > 1 && (
          <>
            <button onClick={() => onChange(1)} className={pageNum(false)}>1</button>
            {pages[0] > 2 && <span className="px-1 text-gray-400 text-xs">…</span>}
          </>
        )}

        {pages.map((p) => (
          <button key={p} onClick={() => onChange(p)} className={pageNum(p === page)}>
            {p}
          </button>
        ))}

        {pages[pages.length - 1] < lastPage && (
          <>
            {pages[pages.length - 1] < lastPage - 1 && (
              <span className="px-1 text-gray-400 text-xs">…</span>
            )}
            <button onClick={() => onChange(lastPage)} className={pageNum(false)}>
              {lastPage}
            </button>
          </>
        )}

        {/* Suivante */}
        <button
          onClick={() => onChange(page + 1)}
          disabled={page >= lastPage}
          className={pageBtn(page >= lastPage)}
        >
          <ChevronRight className="w-3.5 h-3.5" />
        </button>

        {/* Dernière */}
        <button
          onClick={() => onChange(lastPage)}
          disabled={page >= lastPage}
          className={pageBtn(page >= lastPage)}
          title="Dernière page"
        >
          <ChevronsRight className="w-3.5 h-3.5" />
        </button>
      </div>
    </div>
  )
}

function pageBtn(disabled: boolean) {
  return cn(
    'p-1.5 rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-900 transition-colors',
    disabled && 'opacity-30 pointer-events-none'
  )
}

function pageNum(active: boolean) {
  return cn(
    'min-w-[28px] h-7 px-2 rounded-md text-xs font-medium transition-colors',
    active
      ? 'bg-[#055f2d] text-white'
      : 'text-gray-600 hover:bg-gray-100'
  )
}
