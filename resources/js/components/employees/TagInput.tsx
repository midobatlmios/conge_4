import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { X } from 'lucide-react';
import { useState } from 'react';

interface TagInputProps {
    id: string;
    value: string[];
    onChange: (tags: string[]) => void;
    /** Tags the company already uses. */
    known: string[];
}

/** Free tags: Enter, a comma or leaving the field adds what is typed. */
export default function TagInput({ id, value, onChange, known }: TagInputProps) {
    const [text, setText] = useState('');

    const add = (typed: string) => {
        const tag = typed.trim().slice(0, 30);
        setText('');
        if (tag && !value.some((one) => one.toLowerCase() === tag.toLowerCase())) onChange([...value, tag]);
    };

    return (
        <div className="space-y-2">
            {value.length > 0 && (
                <div className="flex flex-wrap gap-1">
                    {value.map((tag) => (
                        <Badge key={tag} variant="secondary" className="gap-1">
                            {tag}
                            <button
                                type="button"
                                aria-label={t('Retirer l’étiquette :tag', { tag })}
                                className="-me-1 rounded-sm p-1"
                                onClick={() => onChange(value.filter((one) => one !== tag))}
                            >
                                <X className="h-3 w-3" />
                            </button>
                        </Badge>
                    ))}
                </div>
            )}
            <Input
                id={id}
                list={`${id}-known`}
                value={text}
                maxLength={31}
                disabled={value.length >= 10}
                placeholder={t('Ex. : visa, original reçu')}
                onChange={(e) => (e.target.value.endsWith(',') ? add(e.target.value.slice(0, -1)) : setText(e.target.value))}
                onKeyDown={(e) => {
                    if (e.key === 'Enter' && text.trim()) {
                        e.preventDefault();
                        add(text);
                    }
                }}
                onBlur={() => add(text)}
            />
            <datalist id={`${id}-known`}>
                {known
                    .filter((tag) => !value.includes(tag))
                    .map((tag) => (
                        <option key={tag} value={tag} />
                    ))}
            </datalist>
            <p className="text-muted-foreground text-xs">{t('Entrée ou virgule pour ajouter ; 10 au plus.')}</p>
        </div>
    );
}
