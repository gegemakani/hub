import { cn } from '@/lib/utils'
import type { LucideIcon } from 'lucide-react'

interface StatCardProps {
  label:     string
  value:     number | string
  icon:      LucideIcon
  color:     'blue' | 'amber' | 'green' | 'red' | 'purple' | 'gray'
  trend?:    { value: number; label: string }
  loading?:  boolean
  className?: string
}

const COLOR_MAP = {
  blue:   { bg: 'bg-blue-50',   icon: 'text-blue-600',   border: 'border-blue-100' },
  amber:  { bg: 'bg-amber-50',  icon: 'text-amber-600',  border: 'border-amber-100' },
  green:  { bg: 'bg-green-50',  icon: 'text-green-600',  border: 'border-green-100' },
  red:    { bg: 'bg-red-50',    icon: 'text-red-600',    border: 'border-red-100' },
  purple: { bg: 'bg-purple-50', icon: 'text-purple-600', border: 'border-purple-100' },
  gray:   { bg: 'bg-gray-50',   icon: 'text-gray-600',   border: 'border-gray-100' },
}

export function StatCard({ label, value, icon: Icon, color, trend, loading, className }: StatCardProps) {
  const c = COLOR_MAP[color]

  if (loading) {
    return (
      <div className={cn('card border animate-pulse', c.border, className)}>
        <div className="flex items-center gap-4">
          <div className={cn('w-11 h-11 rounded-xl flex-shrink-0', c.bg)} />
          <div className="flex-1 space-y-2">
            <div className="h-3 bg-gray-200 rounded w-20" />
            <div className="h-6 bg-gray-200 rounded w-12" />
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className={cn('card border hover:shadow-md transition-shadow', c.border, className)}>
      <div className="flex items-center gap-4">
        <div className={cn('w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0', c.bg)}>
          <Icon className={cn('w-5 h-5', c.icon)} />
        </div>
        <div className="flex-1 min-w-0">
          <p className="text-2xl font-bold text-gray-900 leading-tight">{value}</p>
          <p className="text-xs text-gray-500 truncate mt-0.5">{label}</p>
          {trend && (
            <p className={cn('text-xs mt-0.5', trend.value >= 0 ? 'text-green-600' : 'text-red-600')}>
              {trend.value >= 0 ? '+' : ''}{trend.value} {trend.label}
            </p>
          )}
        </div>
      </div>
    </div>
  )
}
