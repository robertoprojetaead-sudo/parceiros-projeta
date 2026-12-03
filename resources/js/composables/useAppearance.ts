// CertFlow é tema único (claro) nesta fase — nenhuma classe `dark` é aplicada.
export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    document.documentElement.classList.remove('dark');
}
