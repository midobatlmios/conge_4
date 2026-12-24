import AppToaster from '@/components/app-toaster';
import ConfirmDialogHost from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Link, router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { type PropsWithChildren } from 'react';

type PlatformAdmin = { id: number; name: string; email: string };

/** The platform administration's pages (admin.{domain} or /plateforme, 8.28): in French only, for the platform owner. */
export default function PlatformLayout({ children }: PropsWithChildren) {
    const { name, platformAdmin } = usePage<{ name: string; platformAdmin: PlatformAdmin | null }>().props;

    return (
        <div className="bg-muted/30 text-foreground min-h-svh">
            <header className="bg-background border-b">
                <div className="mx-auto flex h-16 max-w-6xl items-center gap-4 px-5 md:px-8">
                    <Link href={route('platform.dashboard')} className="inline-flex min-h-11 items-center gap-2.5 font-semibold">
                        <span className="grid size-8 place-items-center rounded-md bg-[#C71618] text-sm text-white" aria-hidden>
                            {name.charAt(0)}
                        </span>
                        <span>{name}</span>
                        <span className="text-muted-foreground text-sm font-normal">· Administration</span>
                    </Link>
                    {platformAdmin && (
                        <nav className="ms-4 flex items-center gap-1" aria-label="Navigation de l'administration">
                            {[
                                { label: 'Accueil', name: 'platform.dashboard', match: 'platform.dashboard' },
                                { label: 'Entreprises', name: 'platform.companies.index', match: 'platform.companies.*' },
                                { label: 'Aide', name: 'platform.help', match: 'platform.help' },
                            ].map((item) => (
                                <Link
                                    key={item.name}
                                    href={route(item.name)}
                                    aria-current={route().current(item.match) ? 'page' : undefined}
                                    className="text-muted-foreground hover:text-foreground aria-[current=page]:bg-muted aria-[current=page]:text-foreground inline-flex min-h-9 items-center rounded-md px-3 text-sm"
                                >
                                    {item.label}
                                </Link>
                            ))}
                        </nav>
                    )}
                    {platformAdmin && (
                        <div className="ms-auto flex items-center gap-3">
                            <span className="text-muted-foreground hidden text-sm sm:inline">{platformAdmin.name}</span>
                            <Button variant="outline" size="sm" onClick={() => router.post(route('platform.logout'))}>
                                <LogOut className="size-4" aria-hidden />
                                Se déconnecter
                            </Button>
                        </div>
                    )}
                </div>
            </header>
            <main className="mx-auto max-w-6xl px-5 py-8 md:px-8">{children}</main>
            <AppToaster />
            <ConfirmDialogHost />
        </div>
    );
}
