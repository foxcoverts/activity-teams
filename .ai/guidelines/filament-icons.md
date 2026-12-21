## Filament icons

Prefer icons in this order:

1. **Heroicon** (`Filament\Support\Icons\Heroicon`) whenever a suitable glyph exists. Use outlined vs solid the way neighbouring Filament code already does.
2. **Lucide** (`mallardduck/blade-lucide-icons`, Blade name `lucide-{name}`) only when Heroicons has no suitable glyph. Pass that string to `->icon()` / `HasIcon::getIcon()`.
3. Do not add further icon packages without approval. Do not migrate existing Heroicons to Lucide, and do not replace Filament chrome icons.
