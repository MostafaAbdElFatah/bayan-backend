import { useCallback } from 'react';
import { getInitials } from '@/shared/utils/initials';

export type GetInitialsFn = (fullName: string) => string;

export function useInitials(): GetInitialsFn {
    return useCallback((fullName: string): string => getInitials(fullName), []);
}
