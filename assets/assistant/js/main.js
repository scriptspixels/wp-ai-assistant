/**
 * S+P Assistant — entry point (homepage).
 *
 * Wires the homepage contact section to the full-screen assistant overlay and exposes
 * a small API for integration/testing:
 *
 *   window.SPAssistant.open() / .close() / .reset()
 *   window.SPAssistant.setAdapter( { sendMessage, submitBrief, transcribe? } )   // see adapter.js
 *   window.SPAssistant.getState()
 */

import { createStore } from '@sp-assistant/store';
import { createConversation } from '@sp-assistant/conversation';
import { createUI } from '@sp-assistant/ui';
import { setAdapter, createRestAdapter, AssistantUnavailableError } from '@sp-assistant/adapter';

function readConfig() {
	const el = document.getElementById( 'wp-script-module-data-sp-assistant' );
	try {
		return el ? JSON.parse( el.textContent ) : {};
	} catch ( e ) {
		return {};
	}
}

function boot() {
	const config = { iconsUrl: '', contactName: 'Scripts + Pixels', ...readConfig() };
	if ( config.restUrl ) {
		setAdapter( createRestAdapter( config.restUrl ) );
	}
	const root = document.createElement( 'div' );
	root.className = 'spa-root';
	document.body.appendChild( root );

	const store = createStore();
	const conversation = createConversation( store );
	const ui = createUI( { root, store, conversation, config } );

	// "Start a Conversation" (any element with data-sp-assistant-open).
	document.addEventListener( 'click', ( e ) => {
		const trigger = e.target.closest( '[data-sp-assistant-open]' );
		if ( trigger ) {
			e.preventDefault();
			ui.open();
		}
	} );

	// Traditional form: expand it, scroll to it, focus the first field.
	const formToggle = document.querySelector( '[data-sp-form-toggle]' );
	const formWrap = document.getElementById( 'sp-contact-form-wrap' );
	const openForm = ( focus = true ) => {
		if ( ! formWrap ) {
			return;
		}
		formWrap.hidden = false;
		formToggle && formToggle.setAttribute( 'aria-expanded', 'true' );
		requestAnimationFrame( () => {
			// Stop just above the buttons (below the fixed header), with the form opening underneath.
			const anchor = formToggle ? formToggle.closest( '.sp-contact-actions__row' ) || formToggle : formWrap;
			// The theme's fixed header (#masthead) has 0 height; its visible bar is the first child.
			const bar = document.querySelector( '#masthead > *' );
			const headerBottom = bar ? Math.max( 0, bar.getBoundingClientRect().bottom ) : 0;
			window.scrollTo( {
				top: window.scrollY + anchor.getBoundingClientRect().top - headerBottom - 24,
				behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth',
			} );
			if ( focus ) {
				const first = formWrap.querySelector( 'select, input:not([type="hidden"]), textarea' );
				first && first.focus( { preventScroll: true } );
			}
		} );
	};
	formToggle && formToggle.addEventListener( 'click', ( e ) => {
		e.preventDefault();
		if ( formWrap.hidden ) {
			openForm();
		} else {
			formWrap.hidden = true;
			formToggle.setAttribute( 'aria-expanded', 'false' );
		}
	} );
	playContactGlowWhenVisible();

	document.addEventListener( 'sp-assistant:open-form', () => openForm() );
	if ( window.location.hash === '#contact-form' ) {
		openForm( false );
	}

	window.SPAssistant = {
		open: () => ui.open(),
		close: () => ui.close(),
		reset: () => conversation.reset(),
		setAdapter,
		AssistantUnavailableError,
		getState: () => store.snapshot(),
	};
	document.dispatchEvent( new CustomEvent( 'sp-assistant:ready' ) );
}

function playContactGlowWhenVisible() {
	const buttons = document.querySelectorAll( '.sp-contact-start' );
	if ( ! buttons.length || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	const start = ( button ) => button.classList.add( 'sp-contact-start--play' );
	if ( ! ( 'IntersectionObserver' in window ) ) {
		buttons.forEach( start );
		return;
	}
	const observer = new IntersectionObserver( ( entries ) => {
		entries.forEach( ( entry ) => {
			if ( ! entry.isIntersecting ) {
				return;
			}
			start( entry.target );
			observer.unobserve( entry.target );
		} );
	}, { threshold: 0.6 } );
	buttons.forEach( ( button ) => observer.observe( button ) );
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
