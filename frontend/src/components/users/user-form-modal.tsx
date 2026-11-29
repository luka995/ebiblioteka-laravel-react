import { useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useTranslation } from 'react-i18next'
import { Building2 } from 'lucide-react'
import { api, apiPaths, ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Checkbox } from '@/components/ui/checkbox'
import { LibrarySelect, type LibraryOption } from '@/components/libraries/library-select'
import { useAuth } from '@/hooks/useAuth'
import type { RoleOption, RoleValue, User } from '@/types'

interface UserFormModalProps {
  open: boolean
  onClose: () => void
  onSuccess: (label: string) => void
  user?: User | null
}

interface MembershipDraft {
  id: number
  name: string
  role: RoleValue
}

export function UserFormModal({ open, onClose, onSuccess, user }: UserFormModalProps) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { user: actor, activeLibrary } = useAuth()
  const editing = Boolean(user)
  const isSuperAdmin = actor?.is_super_admin === true
  const [memberships, setMemberships] = useState<MembershipDraft[]>([])
  const [activeRole, setActiveRole] = useState<RoleValue>('user')
  const [regenerateBarcode, setRegenerateBarcode] = useState(false)

  const rolesQuery = useQuery({
    queryKey: ['roles', 'assignable'],
    queryFn: async () => {
      const response = await api.get<{ roles: RoleOption[] }>(apiPaths.rolesAssignable)
      return response.roles
    },
  })

  const schema = useMemo(
    () =>
      z.object({
        first_name: z.string().trim().min(1, t('errors.required')).max(255),
        last_name: z.string().trim().min(1, t('errors.required')).max(255),
        username: z
          .string()
          .trim()
          .regex(/^[a-zA-Z0-9_.-]+$/, t('errors.usernameInvalid'))
          .max(255)
          .optional()
          .or(z.literal('')),
        email: editing
          ? z.string().trim().max(255).email(t('errors.emailInvalid')).optional().or(z.literal(''))
          : z.string().trim().min(1, t('errors.required')).email(t('errors.emailInvalid')).max(255),
        password: editing ? z.string().optional().or(z.literal('')) : z.string().min(8, t('errors.minPassword')),
        jmbg: z.string().trim().regex(/^\d{13}$/, t('errors.jmbgInvalid')).optional().or(z.literal('')),
        address: z.string().trim().max(255).optional().or(z.literal('')),
        city: z.string().trim().max(255).optional().or(z.literal('')),
        post_code: z.string().trim().max(20).optional().or(z.literal('')),
      }),
    [editing, t],
  )

  type FormValues = z.infer<typeof schema>

  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    mode: 'onTouched',
    defaultValues: {
      first_name: '',
      last_name: '',
      username: '',
      email: '',
      password: '',
      jmbg: '',
      address: '',
      city: '',
      post_code: '',
    },
  })

  useEffect(() => {
    if (!open) return

    form.reset({
      first_name: user?.first_name ?? '',
      last_name: user?.last_name ?? '',
      username: user?.username ?? '',
      email: user?.email ?? '',
      password: '',
      jmbg: user?.jmbg ?? '',
      address: user?.address ?? '',
      city: user?.city ?? '',
      post_code: user?.post_code ?? '',
    })

    setMemberships(
      isSuperAdmin
        ? (user?.libraries ?? []).map((library) => ({
            id: library.id,
            name: library.name,
            role: library.role,
          }))
        : [],
    )

    const currentRole = activeLibrary
      ? user?.libraries?.find((library) => library.id === activeLibrary.id)?.role
      : null

    setActiveRole(currentRole ?? 'user')
    setRegenerateBarcode(false)
  }, [open, user, form, isSuperAdmin, activeLibrary]) // eslint-disable-line react-hooks/exhaustive-deps

  const handleLibrariesChange = (next: LibraryOption[]) => {
    setMemberships((current) =>
      next.map((library) => ({
        id: library.id,
        name: library.name,
        role: current.find((item) => item.id === library.id)?.role ?? 'user',
      })),
    )
  }

  const setMembershipRole = (id: number, role: RoleValue) => {
    setMemberships((current) =>
      current.map((membership) => (membership.id === id ? { ...membership, role } : membership)),
    )
  }

  const onSubmit = form.handleSubmit(async (values) => {
    const libraries = isSuperAdmin
      ? memberships.map((membership) => ({ id: membership.id, role: membership.role }))
      : activeLibrary
        ? [{ id: activeLibrary.id, role: activeRole }]
        : []

    const payload = {
      first_name: values.first_name,
      last_name: values.last_name,
      username: values.username || null,
      email: values.email || null,
      jmbg: values.jmbg || null,
      address: values.address || null,
      city: values.city || null,
      post_code: values.post_code || null,
      ...(editing ? { regenerate_barcode: regenerateBarcode } : {}),
      libraries,
      ...(values.password ? { password: values.password } : {}),
    }

    try {
      if (editing && user) {
        await api.put(apiPaths.user(user.id), payload)
      } else {
        await api.post(apiPaths.users, payload)
      }
      await queryClient.invalidateQueries({ queryKey: ['users'] })
      onSuccess(values.email ?? '')
      onClose()
    } catch (error) {
      if (error instanceof ApiError) {
        const validationErrors = error.validationErrors
        if (validationErrors) {
          Object.entries(validationErrors).forEach(([field, messages]) => {
            form.setError(field as keyof FormValues, { message: messages[0] })
          })
        }
      }
    }
  })

  return (
    <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle className="font-brand-heading text-xl">
            {editing ? t('users.editTitle') : t('users.formTitle')}
          </DialogTitle>
          <DialogDescription>
            {editing ? t('users.editSubtitle') : t('users.formSubtitle')}
          </DialogDescription>
        </DialogHeader>

        <Form {...form}>
          <form onSubmit={onSubmit} className="space-y-4" noValidate>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormField
                control={form.control}
                name="first_name"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>{t('fields.firstName')}</FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.firstName')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="last_name"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>{t('fields.lastName')}</FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.lastName')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <FormField
                control={form.control}
                name="username"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.username')}{' '}
                      <span className="font-normal text-muted-foreground">({t('fields.optional')})</span>
                    </FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.username')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="email"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.email')}{' '}
                      {editing ? <span className="font-normal text-muted-foreground">({t('fields.optional')})</span> : null}
                    </FormLabel>
                    <FormControl>
                      <Input type="email" placeholder={t('fields.email')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            {!editing ? (
              <FormField
                control={form.control}
                name="password"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>{t('fields.password')}</FormLabel>
                    <FormControl>
                      <Input type="password" placeholder={t('fields.password')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            ) : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <FormField
                control={form.control}
                name="jmbg"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.jmbg')}{' '}
                      <span className="font-normal text-muted-foreground">({t('fields.optional')})</span>
                    </FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.jmbg')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="address"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.address')}{' '}
                      <span className="font-normal text-muted-foreground">({t('fields.optional')})</span>
                    </FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.address')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <FormField
                control={form.control}
                name="city"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.city')}{' '}
                      <span className="font-normal text-muted-foreground">({t('fields.optional')})</span>
                    </FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.city')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
              <FormField
                control={form.control}
                name="post_code"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>
                      {t('fields.postCode')}{' '}
                      <span className="font-normal text-muted-foreground">({t('fields.optional')})</span>
                    </FormLabel>
                    <FormControl>
                      <Input placeholder={t('fields.postCode')} {...field} />
                    </FormControl>
                    <FormMessage />
                  </FormItem>
                )}
              />
            </div>

            <div className="space-y-3">
              <Label>{t('users.membershipRoles')}</Label>

              {isSuperAdmin ? (
                <>
                  <LibrarySelect value={memberships} onChange={handleLibrariesChange} />
                  {memberships.length > 0 ? (
                    <div className="space-y-2">
                      {memberships.map((membership) => (
                        <div key={membership.id} className="flex items-center gap-3 rounded-md border p-2">
                          <span className="min-w-0 flex-1 truncate text-sm">{membership.name}</span>
                          <Select
                            value={membership.role}
                            onValueChange={(value) => setMembershipRole(membership.id, value as RoleValue)}
                          >
                            <SelectTrigger className="w-44">
                              <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                              {rolesQuery.data?.map((role) => (
                                <SelectItem key={role.value} value={role.value}>
                                  {role.label}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="text-sm text-muted-foreground">{t('users.noMemberships')}</p>
                  )}
                </>
              ) : activeLibrary ? (
                <div className="flex items-start gap-3 rounded-md border bg-muted/40 px-3 py-2.5">
                  <Building2 className="mt-0.5 size-4 shrink-0 text-brand" />
                  <div className="min-w-0 flex-1">
                    <p className="text-sm text-muted-foreground">
                      {t('users.librariesActiveLibrary', { library: activeLibrary.name })}
                    </p>
                  </div>
                  <Select value={activeRole} onValueChange={(value) => setActiveRole(value as RoleValue)}>
                    <SelectTrigger className="w-44">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {rolesQuery.data?.map((role) => (
                        <SelectItem key={role.value} value={role.value}>
                          {role.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">{t('users.activeLibraryRequired')}</p>
              )}
            </div>

            {editing ? (
              <label className="flex items-start gap-3 rounded-md border bg-muted/40 px-3 py-2.5 text-sm">
                <Checkbox
                  checked={regenerateBarcode}
                  onCheckedChange={(checked) => setRegenerateBarcode(checked === true)}
                  className="mt-0.5"
                />
                <span>{t('users.regenerateBarcode')}</span>
              </label>
            ) : null}

            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" variant="outline" onClick={onClose}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" variant="brand" disabled={form.formState.isSubmitting}>
                {t('common.save')}
              </Button>
            </div>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
