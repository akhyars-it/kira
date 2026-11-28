/** Jumping without animation also makes the Android WebView redraw the whole page. */
export const scrollToTop = (): void =>
    window.scrollTo({ top: 0, behavior: 'instant' });
