import { TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { ApiKey } from './types';

/** Stops a program for good, with the password. */
export default function RevokeDialog({ apiKey, onClose }: { apiKey: ApiKey; onClose: () => void }) {
    const form = useForm({ password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.delete(route('admin.api.destroy', apiKey.id), { preserveScroll: true, onSuccess: onClose, onError: () => form.reset() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{t('Retirer la clé de « :name » ?', { name: apiKey.name })}</DialogTitle>
                        <DialogDescription>
                            {t(
                                'Ce logiciel ne pourra plus rien lire, tout de suite et pour de bon. Il garde ce qu’il a déjà lu : demandez à celui qui le gère de le supprimer.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <TextField
                        id="revoke-password"
                        type="password"
                        label={t('Votre mot de passe')}
                        value={form.data.password}
                        onValue={(value) => form.setData('password', value)}
                        error={form.errors.password}
                        autoComplete="current-password"
                        required
                    />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Annuler')}
                        </Button>
                        <Button type="submit" variant="destructive" disabled={form.processing}>
                            {t('Retirer la clé')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
