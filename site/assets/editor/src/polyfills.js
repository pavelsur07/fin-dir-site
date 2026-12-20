// Старые WebView: библиотеки редактора используют .at(), остальное понижает esbuild (target).
for (const type of [Array, String]) {
    if (!type.prototype.at) {
        Object.defineProperty(type.prototype, 'at', {
            value(index) {
                const position = Math.trunc(index) || 0;
                return this[position < 0 ? this.length + position : position];
            },
            writable: true,
            configurable: true,
        });
    }
}
