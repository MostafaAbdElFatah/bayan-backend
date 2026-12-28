import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/shared/components/ui/input/input';
import { cn } from '@/shared/lib/utils';

export default function PasswordInput({
    className,
    style,
    ref,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & { ref?: Ref<HTMLInputElement> }) {
    const [showPassword, setShowPassword] = useState(false);
    const { t } = useTranslation('common');

    return (
        <div className="relative">
            <Input
                type={showPassword ? 'text' : 'password'}
                className={cn('pe-10 ltr:pr-10 rtl:pl-10', className)}
                style={{ paddingInlineEnd: '2.5rem', ...style }}
                ref={ref}
                {...props}
            />
            <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                style={{ insetInlineEnd: 0 }}
                className="absolute inset-y-0 inset-e-0 flex items-center rounded-e-md px-3 text-muted-foreground hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none ltr:right-0 rtl:left-0"
                aria-label={
                    showPassword
                        ? t('actions.hidePassword')
                        : t('actions.showPassword')
                }
                tabIndex={-1}
            >
                {showPassword ? (
                    <EyeOff className="size-4" />
                ) : (
                    <Eye className="size-4" />
                )}
            </button>
        </div>
    );
}
