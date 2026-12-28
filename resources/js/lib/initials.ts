function getFirstCharacter(value: string): string {
    return Array.from(value)[0] ?? '';
}

export function getInitials(fullName: string): string {
    const names = fullName.trim().split(/\s+/u).filter(Boolean);

    if (names.length === 0) {
        return '';
    }

    if (names.length === 1) {
        return getFirstCharacter(names[0]).toUpperCase();
    }

    const firstInitial = getFirstCharacter(names[0]);
    const lastInitial = getFirstCharacter(names[names.length - 1]);

    return `${firstInitial}${lastInitial}`.toUpperCase();
}
