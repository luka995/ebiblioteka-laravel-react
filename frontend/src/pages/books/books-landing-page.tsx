import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Archive, BookCheck, BookOpen, ClipboardList, FileSpreadsheet, FileText, Library, ScanBarcode } from 'lucide-react'
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuth } from '@/hooks/useAuth'

export function BooksLandingPage() {
  const { t } = useTranslation()
  const { can } = useAuth()

  if (!can('books.viewAny')) {
    return <p className="text-sm text-muted-foreground">{t('errors.forbidden')}</p>
  }

  const cards = [
    {
      to: '/books/titles',
      icon: BookOpen,
      title: t('books.cards.titlesTitle'),
      description: t('books.cards.titlesDescription'),
    },
    {
      to: '/books/copies',
      icon: Library,
      title: t('books.cards.copiesTitle'),
      description: t('books.cards.copiesDescription'),
    },
    {
      to: '/books/archive',
      icon: Archive,
      title: t('books.cards.archiveTitle'),
      description: t('books.cards.archiveDescription'),
    },
    {
      to: '/books/inventory-books',
      icon: FileText,
      title: t('books.cards.inventoryTitle'),
      description: t('books.cards.inventoryDescription'),
    },
    ...(can('book_copies.viewAny')
      ? [{
          to: '/revision',
          icon: ScanBarcode,
          title: t('revision.title'),
          description: t('revision.subtitle'),
        }]
      : []),
    {
      to: '/books/barcode-print',
      icon: ScanBarcode,
      title: t('books.cards.barcodePrintTitle'),
      description: t('books.cards.barcodePrintDescription'),
    },
    ...(can('book_imports.viewAny')
      ? [{
          to: '/books/imports',
          icon: FileSpreadsheet,
          title: t('bookImports.title'),
          description: t('bookImports.subtitle'),
        }]
      : []),
    ...(can('reservations.viewAny')
      ? [{
          to: '/reservations/library',
          icon: ClipboardList,
          title: t('books.cards.libraryReservationsTitle'),
          description: t('books.cards.libraryReservationsDescription'),
        }]
      : []),
    ...(can('borrows.viewAny')
      ? [{
          to: '/borrows/library',
          icon: BookCheck,
          title: t('books.cards.libraryBorrowsTitle'),
          description: t('books.cards.libraryBorrowsDescription'),
        }]
      : []),
  ]

  return (
    <div className="mx-auto max-w-5xl space-y-6">
      <div>
        <h2 className="font-brand-heading text-2xl font-bold tracking-tight">{t('books.title')}</h2>
        <p className="mt-1 text-sm text-muted-foreground">{t('books.subtitle')}</p>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        {cards.map((card) => (
          <Link key={card.to} to={card.to} className="group">
            <Card className="h-full transition-colors group-hover:border-brand-accent">
              <CardHeader>
                <span className="flex size-11 items-center justify-center rounded-lg bg-brand-accent/25 text-brand">
                  <card.icon className="size-5" />
                </span>
                <CardTitle className="mt-3 font-brand-heading text-lg">{card.title}</CardTitle>
                <CardDescription>{card.description}</CardDescription>
              </CardHeader>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  )
}
