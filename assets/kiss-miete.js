/* Kalender blättern, Tage anklicken, Preis zeigen. Ohne Skript funktionieren die Datumsfelder allein. */
document.querySelectorAll( '.km-booking' ).forEach( ( root ) => {
	const form = root.querySelector( '.km-form' );
	const from = form.elements.km_from;
	const to = form.elements.km_to || null;
	const discount = form.elements.km_discount || null;
	const total = form.querySelector( '.km-total' );
	const months = [ ...root.querySelectorAll( '.km-month' ) ];
	const nav = root.querySelector( '.km-nav' );
	const [ back, next ] = nav.children;
	const days = new Map( [ ...root.querySelectorAll( '[data-day]' ) ].map( ( button ) => [ button.dataset.day, button ] ) );
	const max = Number( form.dataset.max );
	const min = Number( form.dataset.min );
	const addDays = ( day, count ) => new Date( Date.parse( day + 'T00:00Z' ) + count * 864e5 ).toISOString().slice( 0, 10 );
	let shown = 0;

	function show( index ) {
		shown = Math.max( 0, Math.min( months.length - 1, index ) );
		months.forEach( ( month, i ) => ( month.hidden = i !== shown ) );
		back.disabled = shown === 0;
		next.disabled = shown === months.length - 1;
	}
	nav.hidden = false;
	back.addEventListener( 'click', () => show( shown - 1 ) );
	next.addEventListener( 'click', () => show( shown + 1 ) );

	function refresh() {
		const start = from.value;
		const end = to ? to.value : start;
		const chosen = [];
		let missing = false;
		for ( let day = start; start && end && day <= end && chosen.length <= max; day = addDays( day, 1 ) ) {
			chosen.push( day );
			missing = missing || ! days.has( day );
		}
		days.forEach( ( button, day ) => button.setAttribute( 'aria-pressed', chosen.includes( day ) || day === start ) );
		( to || from ).setCustomValidity( missing ? form.dataset.taken : '' );
		total.hidden = missing || ! chosen.length || chosen.length < min || chosen.length > max;
		if ( ! total.hidden ) {
			const sum = chosen.reduce( ( all, day ) => all + Number( days.get( day ).dataset.price ), 0 );
			const cents = Math.max( 0, sum - ( discount && discount.checked ? Number( form.dataset.discount ) : 0 ) );
			total.querySelector( 'strong' ).textContent = form.dataset.currency + ' ' + ( cents / 100 ).toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 2 } );
		}
	}
	days.forEach( ( button, day ) => button.addEventListener( 'click', () => {
		// Zweiter Klick auf einen späteren Tag wählt den Zeitraum, sonst beginnt die Auswahl neu.
		if ( to && from.value && day > from.value && to.value === addDays( from.value, min - 1 ) && day <= addDays( from.value, max - 1 ) ) {
			to.value = day;
		} else {
			from.value = day;
			if ( to ) {
				to.value = addDays( day, min - 1 );
			}
		}
		refresh();
	} ) );
	form.addEventListener( 'input', refresh );

	const start = days.get( from.value );
	show( start ? months.indexOf( start.closest( '.km-month' ) ) : 0 );
	refresh();
} );
