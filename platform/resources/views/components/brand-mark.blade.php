@props(['class' => 'h-9 w-9'])

{{--
    Znak brenda — JEDNO mjesto za logo (header, footer, ikona aplikacije, e-mailovi).

    Ranije je ovdje stajao slovni monogram u obojenom kvadratu ("DH", pa "MZ"). Inicijali u
    kvadratu su najgeneričniji mogući znak: ne kažu čime se firma bavi, ne pamte se, i izgledaju
    kao placeholder — a i bili su placeholder (LAUNCH-CHECKLIST.md § 4).

    Ovaj znak je zub crtan geometrijski: simetrična kruna, dva korijena, bez obrisa i bez sjena.
    Radi na 20 px u headeru jednako kao na 512 px kao ikona na telefonu, što je jedini stvaran
    test znaka. Boja se nasljeđuje kroz `currentColor`, pa isti fajl služi i na svijetloj i na
    tamnoj podlozi bez druge varijante.
--}}
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 32 32" fill="none" aria-hidden="true">
    <path d="M16 3.4c-5.9 0-10.6 3.9-10.6 9 0 3.2 1.2 5.8 2.4 8.7.9 2.3 1.4 5 1.8 6.9.3 1.4 2.2 1.6 2.8.3.8-1.9 1.5-4.8 2.4-6.2.5-.8 1.9-.8 2.4 0 .9 1.4 1.6 4.3 2.4 6.2.6 1.3 2.5 1.1 2.8-.3.4-1.9.9-4.6 1.8-6.9 1.2-2.9 2.4-5.5 2.4-8.7 0-5.1-4.7-9-10.6-9Z"
          fill="currentColor"/>
    {{-- Odsjaj: jedini dekorativni potez, daje znaku dubinu bez druge boje. --}}
    <path d="M11.4 8.4c1.1-1.2 2.7-2 4.3-2.2" stroke="#fff" stroke-opacity=".55" stroke-width="1.8" stroke-linecap="round"/>
</svg>
