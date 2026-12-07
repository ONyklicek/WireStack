---
order: 20
summary: Blade komponenta, kterou váš layout jmenuje, sloty, které vystavuje, přihlašovací rám vedle ní a kam patří přihlášený uživatel.
---

# Layout

Shell je Blade komponenta, ne konfigurační objekt. Váš layout ji jmenuje a plní
její sloty — proto jsou brand, přihlašování i chrome markup, který napíšete, a ne
třída, kterou nastavíte.

## Sloty

| Slot | Kam se dostane | Typický obsah |
| --- | --- | --- |
| `head` | do `<head>`, před vlastní tagy Livewire | `@vite(...)`, meta tagy, font |
| `brand` | vlevo v horní liště | název aplikace, logo |
| `topbar` | horní lišta, za spouštěčem palety | přepínač tenantů, drobečky |
| `user` | konec horní lišty | účet, odhlášení |
| *(výchozí)* | element `<main>` | stránka |

Sloty místo konfigurace jsou záměr: třída, která drží brand, barvy a auth, je
přesně to, co z shellu udělá panel builder — a všechno, co by nesla, je markup,
který umíte napsat sami.

## Menu jako pruh

Od `lg` výš je menu ve výchozím stavu sloupec vedle stránky. Může to být i pruh
pod hlavičkou — pro aplikaci s malým počtem hlavních sekcí a širokými tabulkami,
které tu šířku chtějí:

```php
// config/wire-admin.php
'layout' => [
    'navigation' => 'top',   // 'sidebar' (výchozí) | 'top'
],
```

nebo jen pro jeden layout, `<x-wire-admin::layout navigation="top">`. Hodnota,
která nejmenuje ani jedno, se odmítne výjimkou `NavigationShapeException`, místo
aby se potichu vykreslil sloupec.

Pruh kreslí totéž menu jako sloupec — stejný `Workspace`, stejnou aktivní
položku —, jen ve vlastním tvaru:

| Ve sloupci | V pruhu |
| --- | --- |
| skupina je nadpis nad svými řádky | skupina je **tlačítko**, které otevře panel s jejími řádky |
| položka bez skupiny je řádek | je to odkaz přímo v pruhu |
| skupina s jedinou položkou je nadpis a řádek | je to odkaz — panel s jedním řádkem je kliknutí pro nic |
| děti jsou seznam pod rodičem | jsou odsazené pod ním v tomtéž panelu |
| co se nevejde, se roluje | co se nevejde, jde pod **Další** na konci pruhu |

**Pod `lg` je to šuplík, ať je tvar jakýkoli.** Pruh je tvar pro širokou
obrazovku; na telefonu je menu pořád sloupec otevíraný z hlavičky. Dokument tedy
nese obojí a řádky pruhu mají vlastní jména (`admin-topnav-*`), oddělená od jmen
šuplíku (`admin-nav-*`) — sdílená jména by každý test počítal dvakrát.

**Pruh se nikdy nezalomí.** Je oříznutý od prvního vykreslení, a jakmile ho
prohlížeč změří, položky, které se nevejdou — první, která ne, a každá za ní, aby
pořadí drželo —, se ukážou pod *Další*. V pruhu není co sbalovat, takže přepínač
lišty ani jeho zkratka se nevykreslí.

Z klávesnice se po pruhu chodí ← a →, ↓ na skupině otevře její panel s fokusem
na prvním odkazu, ↑ a ↓ se v něm pohybují a Escape nebo Tab ho zavře — Escape
přitom vrátí fokus tlačítku.

<!-- preview: menu-bar -->

## Přihlašování

Shell má rám pro přihlášení a **žádnou autentizaci**: `<x-wire-admin::auth-layout>` je vycentrovaná karta se stejnou hlavou — rozhodnutí o motivu, assety, interakční vrstva — a bez menu, palety i zvonku, protože nic z toho před existencí uživatele nic neznamená.

```blade
{{-- resources/views/auth/login.blade.php, vykreslené Fortify nebo Breeze --}}
<x-wire-admin::auth-layout :title="__('Přihlášení')">
    <x-slot:brand>{{ config('app.name') }}</x-slot:brand>
    <x-slot:footer><a href="{{ route('password.request') }}">{{ __('Zapomenuté heslo?') }}</a></x-slot:footer>

    <form method="POST" action="{{ route('login') }}">@csrf
        {{-- vaše pole --}}
    </form>
</x-wire-admin::auth-layout>
```

Zbytek vlastní Laravel, a je to záměr: **Fortify** (headless) nebo **Breeze** (scaffolding) už nesou omezení počtu pokusů, tokeny pro reset hesla a jejich expiraci, ověření e-mailu, dvoufaktor i regeneraci session. Panel, který si tohle napíše znovu, vlastní bezpečnostní plochu a nezíská funkci — takže tenhle balíček dodává kartu a ani jednu přihlašovací cestu. Tam, kde obrazovku pro nastavení dvoufázového ověření v panelu *chcete*, ji dodá [modul uživatelů](../modules/teams-and-two-factor.md) a volá vlastní akce Fortify — obrazovka nad vlastníkem, ne druhý vlastník.

Spojuje je middleware, který stejně píšete:

```php
Route::middleware(['web', 'auth'])->prefix('admin')->group(fn () => Route::wireResources());
```

Pro každou [zónu](../panels/routing.md#zony), když jich aplikace má víc — `can:admin` na jedné skupině, `can:business` na druhé — a pro jednotlivé stránky přes `RoutePage::make($page)->permission('users.manage')`, což se stane Laravelím `can:` middlewarem. Všechno odpovídá Gate, takže role ze Spatie i wildcardy z `nyoncode/laravel-permission-extended` fungují, aniž by o nich tenhle balíček věděl.

## Kdo je přihlášený

Shell ukazuje přihlášeného uživatele v rohu, i s menu. Nedodává **žádnou stránku
profilu ani odhlašovací route**, protože nevlastní auth — ty přijdou slotem
`user-menu` a `<x-wire-admin::menu-item>` existuje proto, aby to, co do něj dáte,
vypadalo jako menu, ve kterém to sedí:

```blade
<x-slot:user-menu> <!-- [tl! focus:8] -->
    <x-wire-admin::menu-item :href="route('profile')" icon="outline:user-circle">
        Profil
    </x-wire-admin::menu-item>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <x-wire-admin::menu-item type="submit" icon="outline:arrow-right-start-on-rectangle">
            Odhlásit se
        </x-wire-admin::menu-item>
    </form>
</x-slot:user-menu>
```

[Modul uživatelů](../modules/users.md) dodává stránku profilu pro přihlášeného
uživatele, pokud ji nechcete psát sami.

## Kde sedí účet a sbalovací tlačítko

Obojí ve výchozím stavu sedí v horní liště. Každé se může samostatně přesunout
do paty sloupce s menu:

```php
// config/wire-admin.php
'layout' => [
    'user' => 'sidebar',        // 'topbar' (výchozí) | 'sidebar' — menu účtu
    'rail_toggle' => 'sidebar', // 'topbar' (výchozí) | 'sidebar' — sbalovací tlačítko
],
```

nebo jen pro jeden layout:

```blade
<x-wire-admin::layout user-placement="sidebar" rail-toggle-placement="sidebar">
```

| Nastavení | V horní liště | V patě menu |
| --- | --- | --- |
| `user` | avatar a jméno vpravo nahoře, menu se otevírá dolů | řádek pod menu, menu se otevírá **nahoru**; v railu jen avatar na ose ikon nad ním a jeho menu se vysune přes stránku |
| `rail_toggle` | tlačítko vedle tlačítka menu | úplně poslední řádek, pod účtem, když jsou tam oba |

Menu je stejné, ať sedí kdekoli: slot `user` (váš vlastní spouštěč), slot
`user-menu` i každá položka, kterou zaregistroval balíček — profil z modulu
users, odhlášení z modulu auth — se stěhují spolu, takže přesun nikdy nenechá
odhlášení za sebou. ⌘B sbalí menu, ať je jeho tlačítko kdekoli; je navázané
jednou pro stránku, ne na tlačítko. Hodnota, která nejmenuje ani jedno místo, se
odmítne výjimkou `ChromeSlotException` místo vykreslení v horní liště.

Dva důsledky, které je dobré zvolit vědomě:

- **Na telefonu je sloupec menu šuplík**, takže účet v jeho patě je tam za
  tlačítkem menu — horní lišta pak neříká, kdo je přihlášený. Sbalovací tlačítko
  se na telefonu nekreslí tak jako tak; telefon žádný rail nemá.
- **Váš vlastní spouštěč `user` se stěhuje tak, jak je.** V patě sbaleného menu
  sedí ve sloupci širokém 64 pixelů a jeho markup znáte jen vy: dejte mu úzký
  tvar přes `data-rail-hide` (v railu zmizí) a `data-rail-only` (ukáže se jen tam).

Při `navigation => 'top'` od `lg` výš žádný sloupec není, takže obojí zůstane v
horní liště, ať tu stojí cokoli.

## Související

- [Sidebar](sidebar.md) — menu, které tenhle layout staví vedle stránky
- [Branding a motiv](branding.md) — logo a rozhodnutí o motivu v hlavičce
- [Auth modul](../modules/auth.md) — hotové obrazovky pro rám výše
- [Users modul](../modules/users.md) — profilová stránka do rohového menu
