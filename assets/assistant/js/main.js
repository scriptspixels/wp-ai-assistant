/**
 * Chat entry point. Opens the overlay from [data-sp-assistant-open] and exposes
 * window.SPAssistant.open() / .close() / .reset() / .getState().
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
	const config = { iconsUrl: '', contactName: '', ...readConfig() };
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

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', boot );
} else {
	boot();
}
