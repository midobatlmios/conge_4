import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import SiteLayout, { ACCENT, primaryButton, whatsappLink, type SiteContact } from '@/layouts/site-layout';
import { useT } from '@/lib/i18n';
import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, MessageCircle, Phone } from 'lucide-react';
import { type FormEvent } from 'react';

/**
 * Contact (9.9): WhatsApp and phone when the platform has set them
 * (config/site.php), and a form whose message is e-mailed to the platform.
 */
export default function Contact() {
    const t = useT();
    const { name, siteContact, flash } = usePage<{
        name: string;
        siteContact: SiteContact;
        flash: { success: string | null; error: string | null };
    }>().props;
    const form = useForm({ name: '', company: '', email: '', phone: '', employees: '', message: '', website: '' });
    const { data, setData, errors, processing } = form;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('contact.send'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const field = (key: 'name' | 'company' | 'email' | 'phone' | 'employees', label: string, props: Record<string, unknown> = {}) => (
        <div className="grid gap-2">
            <Label htmlFor={`contact-${key}`}>{label}</Label>
            <Input id={`contact-${key}`} value={data[key]} onChange={(e) => setData(key, e.target.value)} {...props} />
            <InputError message={errors[key]} />
        </div>
    );

    return (
        <SiteLayout>
            <Head title={t('Contact')}>
                <meta name="description" content={t('Une question avant de démarrer ? Écrivez-nous, nous vous répondons nous-mêmes.')} />
            </Head>

            <section className="mx-auto grid max-w-6xl gap-12 px-5 py-16 md:px-8 md:py-24 lg:grid-cols-[0.8fr_1.2fr]">
                <div>
                    <h1 className="text-4xl font-semibold tracking-tight text-balance">{t('Parlons de votre entreprise')}</h1>
                    <p className="text-muted-foreground mt-4 text-lg text-pretty">
                        {t('Une question sur les congés, la paie ou le passage depuis Excel ? Écrivez-nous, nous vous répondons nous-mêmes.')}
                    </p>

                    {(siteContact.whatsapp || siteContact.phone) && (
                        <ul className="mt-8 grid gap-3">
                            {siteContact.whatsapp && (
                                <li>
                                    <a
                                        href={whatsappLink(siteContact.whatsapp, t('Bonjour, j’ai une question sur :app.', { app: name }))}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="bg-card hover:border-foreground/30 flex min-h-11 items-center gap-3 rounded-xl border p-4 transition-colors"
                                    >
                                        <MessageCircle className="size-5 shrink-0" style={{ color: ACCENT }} aria-hidden />
                                        <span>
                                            <span className="block font-semibold">{t('WhatsApp')}</span>
                                            <span className="text-muted-foreground text-sm">
                                                {t('Écrivez-nous, réponse dans la journée ouvrée.')}
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            )}
                            {siteContact.phone && (
                                <li>
                                    <a
                                        href={`tel:${siteContact.phone.replace(/[^\d+]/g, '')}`}
                                        className="bg-card hover:border-foreground/30 flex min-h-11 items-center gap-3 rounded-xl border p-4 transition-colors"
                                    >
                                        <Phone className="size-5 shrink-0" style={{ color: ACCENT }} aria-hidden />
                                        <span>
                                            <span className="block font-semibold">{t('Téléphone')}</span>
                                            <span className="text-muted-foreground text-sm" dir="ltr">
                                                {siteContact.phone}
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            )}
                        </ul>
                    )}
                </div>

                <div className="bg-card rounded-2xl border p-6 md:p-8">
                    {flash.success ? (
                        <div className="flex flex-col items-start gap-4" role="status">
                            <CheckCircle2 className="size-8 text-green-700 dark:text-green-400" aria-hidden />
                            <p className="text-lg font-semibold">{flash.success}</p>
                            <p className="text-muted-foreground">{t('La réponse arrivera à l’adresse e-mail que vous avez indiquée.')}</p>
                        </div>
                    ) : (
                        <form onSubmit={submit} className="grid gap-5" noValidate>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {field('name', t('Nom et prénom'), { autoComplete: 'name', required: true })}
                                {field('company', t('Entreprise (facultatif)'), { autoComplete: 'organization' })}
                                {field('email', t('E-mail'), { type: 'email', autoComplete: 'email', required: true })}
                                {field('phone', t('Téléphone (facultatif)'), { type: 'tel', autoComplete: 'tel' })}
                                {field('employees', t('Nombre d’employés (facultatif)'), { type: 'number', min: 1, inputMode: 'numeric' })}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="contact-message">{t('Message')}</Label>
                                <Textarea
                                    id="contact-message"
                                    rows={5}
                                    required
                                    value={data.message}
                                    onChange={(e) => setData('message', e.target.value)}
                                />
                                <InputError message={errors.message} />
                            </div>
                            {/* Left empty by people, filled by robots. */}
                            <div className="hidden" aria-hidden="true">
                                <label htmlFor="contact-website">Site web</label>
                                <input
                                    id="contact-website"
                                    tabIndex={-1}
                                    autoComplete="off"
                                    value={data.website}
                                    onChange={(e) => setData('website', e.target.value)}
                                />
                            </div>
                            {flash.error && <p className="text-sm text-red-700 dark:text-red-400">{flash.error}</p>}
                            <p className="text-muted-foreground text-xs">
                                {t('Vos coordonnées servent seulement à vous répondre ; elles ne sont pas enregistrées dans l’application.')}
                            </p>
                            <button type="submit" disabled={processing} className={`${primaryButton} justify-self-start disabled:opacity-60`}>
                                {processing ? t('Envoi…') : t('Envoyer le message')}
                            </button>
                        </form>
                    )}
                </div>
            </section>
        </SiteLayout>
    );
}
