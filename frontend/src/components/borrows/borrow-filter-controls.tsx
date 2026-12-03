import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Tag as TagIcon } from 'lucide-react'
import { api, apiPaths } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { BorrowFilterOptions } from '@/types'

export interface BorrowFilters {
  class_id: string
  tag_ids: number[]
}

export const EMPTY_BORROW_FILTERS: BorrowFilters = {
  class_id: '',
  tag_ids: [],
}

const ALL_CLASSES_VALUE = 'all'

interface BorrowFilterControlsProps {
  libraryId: number
  filters: BorrowFilters
  onChange: (filters: BorrowFilters) => void
}

export function BorrowFilterControls({ libraryId, filters, onChange }: BorrowFilterControlsProps) {
  const { t } = useTranslation()

  const optionsQuery = useQuery({
    queryKey: ['borrow-filter-options', libraryId],
    queryFn: async () => {
      const response = await api.get<{ data: BorrowFilterOptions }>(apiPaths.borrowFilterOptions)

      return response.data
    },
    enabled: Boolean(libraryId),
  })

  const classes = optionsQuery.data?.classes ?? []
  const tags = optionsQuery.data?.tags ?? []
  const selectedTagIds = new Set(filters.tag_ids)

  const toggleTag = (tagId: number) => {
    onChange({
      ...filters,
      tag_ids: selectedTagIds.has(tagId)
        ? filters.tag_ids.filter((id) => id !== tagId)
        : [...filters.tag_ids, tagId],
    })
  }

  return (
    <>
      <Select
        value={filters.class_id || ALL_CLASSES_VALUE}
        onValueChange={(value) => {
          onChange({
            ...filters,
            class_id: value === ALL_CLASSES_VALUE ? '' : value,
          })
        }}
      >
        <SelectTrigger className="sm:w-44" aria-label={t('borrows.filters.class')}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={ALL_CLASSES_VALUE}>{t('borrows.filters.classAll')}</SelectItem>
          {classes.map((schoolClass) => (
            <SelectItem key={schoolClass.id} value={String(schoolClass.id)}>
              {schoolClass.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="outline" className="justify-between sm:w-44">
            <span className="flex items-center gap-2">
              <TagIcon />
              {t('borrows.filters.tags')}
            </span>
            {filters.tag_ids.length > 0 ? (
              <Badge variant="secondary">{filters.tag_ids.length}</Badge>
            ) : null}
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="max-h-72 w-56 overflow-y-auto">
          <DropdownMenuLabel>{t('borrows.filters.tags')}</DropdownMenuLabel>
          <DropdownMenuSeparator />

          {optionsQuery.isLoading ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">{t('common.loading')}</p>
          ) : tags.length === 0 ? (
            <p className="px-2 py-1.5 text-sm text-muted-foreground">{t('borrows.filters.noTags')}</p>
          ) : (
            tags.map((tag) => (
              <DropdownMenuCheckboxItem
                key={tag.id}
                checked={selectedTagIds.has(tag.id)}
                onSelect={(event) => event.preventDefault()}
                onCheckedChange={() => toggleTag(tag.id)}
              >
                {tag.name}
              </DropdownMenuCheckboxItem>
            ))
          )}

          {filters.tag_ids.length > 0 ? (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={() => onChange({ ...filters, tag_ids: [] })}>
                {t('borrows.filters.clearTags')}
              </DropdownMenuItem>
            </>
          ) : null}
        </DropdownMenuContent>
      </DropdownMenu>
    </>
  )
}
