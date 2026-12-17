<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
     viewBox="{{ in_array($kind, ['cap', 'round_cap']) ? '0 0 500 400' : '0 0 500 760' }}" color="{{ $fabric }}">
    <defs>
        <linearGradient id="silk" x2="1" y2=".06">
            <stop stop-color="#000" stop-opacity=".68"/><stop offset=".13" stop-color="#000" stop-opacity=".07"/>
            <stop offset=".32" stop-color="#fff" stop-opacity=".075"/><stop offset=".68" stop-color="#000" stop-opacity=".15"/>
            <stop offset=".9" stop-color="#fff" stop-opacity=".035"/><stop offset="1" stop-color="#000" stop-opacity=".57"/>
        </linearGradient>
        <linearGradient id="glint" x1="0" x2=".12" y2="1">
            <stop stop-color="#fff" stop-opacity=".14"/><stop offset=".23" stop-color="#000" stop-opacity=".5"/>
            <stop offset=".41" stop-color="#fff" stop-opacity=".05"/><stop offset=".88" stop-color="#000" stop-opacity=".22"/>
            <stop offset="1" stop-color="#fff" stop-opacity=".07"/>
        </linearGradient>
        <linearGradient id="thread">
            <stop stop-color="#D6A33E"/><stop offset=".19" stop-color="#D6A33E"/>
            <stop offset=".29" stop-color="white" stop-opacity=".48"/><stop offset=".38" stop-color="#D6A33E"/>
            <stop offset=".78" stop-color="#D6A33E"/><stop offset=".87" stop-color="white" stop-opacity=".52"/>
            <stop offset="1" stop-color="#D6A33E"/>
        </linearGradient>
        <g id="tassel">
            <path d="M0 0v19" stroke-width="3" stroke="currentColor"/>
            <path d="M-6 26Q-13 37 -17 112Q0 118 17 112Q13 37 6 26Z" fill="currentColor"/>
            @for($i=-8; $i<=8; $i++)
                <path d="M{{ $i*.7 }} 26L{{ $i*2 }} 113" stroke="{{ $i%2 ? 'white' : 'black' }}" opacity="{{ $i%2 ? '.18' : '.25' }}"/>
            @endfor
            <circle cy="17" r="8" fill="currentColor"/><circle cy="17" r="8" fill="url(#silk)"/>
            <path d="M-7 25h14" stroke-width="5" stroke="currentColor"/><path d="M-7 26h14" stroke="black" opacity=".45"/>
        </g>
    </defs>
    @if($kind === 'cap' || $kind === 'round_cap')
        <path id="crown" d="M118 65H382L394 187{{ $kind === 'cap' ? 'Q330 211 250 252Q170 211 106 187' : 'Q250 260 106 187' }}Z" fill="currentColor"/>
        <path d="M118 65H382L394 187{{ $kind === 'cap' ? 'Q330 211 250 252Q170 211 106 187' : 'Q250 260 106 187' }}Z" fill="url(#silk)"/>
        <path d="M120 68H380L384 110Q250 89 116 110Z" opacity=".34"/>
        <path d="M250 68V{{ $kind === 'cap' ? '250' : '222' }}" stroke="black" opacity=".55"/>
        <path d="M15 47Q8 49 15 56L250 104L485 56Q492 49 485 47L270 20Q250 17 230 20Z" fill="currentColor"/>
        <path d="M15 47Q8 49 15 56L250 104L485 56Q492 49 485 47L270 20Q250 17 230 20Z" fill="url(#glint)"/>
        <path d="M14 54Q250 38 486 54L250 104Z" opacity=".56"/>
        <path d="M39 54V122" stroke="currentColor" stroke-width="5"/>
        <use xlink:href="#tassel" transform="translate(39 117) scale(1.48 2.25)"/>
    @elseif($kind === 'robe')
        <defs>
            <path id="sleeve" d="M158 45Q120 39 105 105L28 325Q89 375 143 384L188 185Z"/>
            <path id="gown" d="M163 49L250 58V732Q228 735 207 730Q178 738 147 728Q114 726 119 718L144 194Q151 82 163 49Z"/>
            <g id="half">
                <use xlink:href="#sleeve" fill="currentColor"/><use xlink:href="#sleeve" fill="url(#silk)"/>
                <path d="M30 325Q98 347 143 384Q102 391 30 325Z" opacity=".86"/>
                @for($i=0; $i<5; $i++)
                    <path d="M{{ 132+$i*5 }} 54L{{ 38+$i*24 }} {{ 326+$i*11 }}l22 7Q127 117 {{ 132+$i*5 }} 54" fill="url(#silk)"/>
                @endfor
                <use xlink:href="#gown" fill="currentColor"/><use xlink:href="#gown" fill="url(#silk)"/>
                @foreach([[159,119,36],[171,145,22],[183,165,30],[195,185,14],[203,199,32],[222,220,25]] as [$x,$bottom,$w])
                    <path d="M{{ $x }} 73Q{{ $x-10 }} 147 {{ $bottom }} 726q{{ $w*.45 }} 9 {{ $w }} 2L{{ $x+11 }} 76Z" fill="url(#silk)"/>
                @endforeach
                <path d="M249 80L249 726" stroke="#000" stroke-width="3"/>
                <path d="M215 19L144 46L159 87Q191 76 250 82V74Z" fill="currentColor" stroke="#111" stroke-opacity=".45"/>
                <path d="M215 19L144 46L159 87Q191 76 250 82V74Z" fill="url(#glint)" opacity=".63"/>
            </g>
        </defs>
        <path d="M215 19H285L250 81Z" fill="#080808"/>
        <use xlink:href="#half"/><use xlink:href="#half" transform="translate(500 0) scale(-1 1)"/>
        <rect x="246" y="83" width="8" height="15" fill="#434344" rx="2"/>
    @else
        <defs>
            <path id="tail" d="M205 39L{{ $kind === 'sash' ? '131 107' : '122 87' }}L123 569L171 618L222 569L221 151Z"/>
            <g id="side">
                <use xlink:href="#tail" fill="currentColor" stroke="#D6A33E" stroke-width="9"/>
                <use xlink:href="#tail" fill="url(#silk)" stroke="url(#thread)" stroke-width="8"/>
                <use xlink:href="#tail" fill="url(#glint)" opacity=".28"/>
                @if($kind === 'sash')
                    <use xlink:href="#tassel" x="171" y="619" color="#D6A33E"/>
                @endif
            </g>
        </defs>
        <g transform="{{ $kind === 'american_sash' ? 'translate(-25 12) scale(1.1 1.16)' : '' }}">
            <path d="M202 38Q250 33 298 38V80Q250 75 202 80Z" fill="currentColor"/>
            <path d="M202 38Q250 33 298 38" fill="none" stroke="#D6A33E" stroke-width="7"/>
            <use xlink:href="#side"/><use xlink:href="#side" transform="translate(500 0) scale(-1 1)"/>
            @if($kind === 'sash')
                <path d="M203 39Q140 80 65 117Q95 165 250 273Q405 165 435 117Q360 80 297 39Z" fill="currentColor"/>
                <path d="M203 39Q140 80 65 117Q95 165 250 273Q405 165 435 117Q360 80 297 39Z" fill="url(#silk)"/>
                <path d="M65 117Q95 165 250 273Q405 165 435 117" stroke="#D6A33E" stroke-width="11" fill="none"/>
                <path d="M65 117Q95 165 250 273Q405 165 435 117" stroke="url(#thread)" stroke-width="10" fill="none"/>
                <use xlink:href="#tassel" x="250" y="275" color="#D6A33E"/>
            @else
                <path d="M204 37L250 62L296 37L281 114L250 142L219 114Z" fill="currentColor" stroke="#D6A33E" stroke-width="6"/>
            @endif
        </g>
    @endif
</svg>
