/**
 * Conversation state — owned by the frontend, not by the AI layer.
 * Persisted to sessionStorage so a refresh resumes the conversation (same browser tab session).
 *
 * State shape:
 * {
 *   version:      1,
 *   open:         boolean                       overlay visible
 *   view:         'welcome' | 'chat' | 'review' | 'sent' | 'error' | 'unavailable'
 *   busy:         null | 'thinking' | 'submitting'
 *   topic:        null | 'development' | 'automation' | 'analytics' | 'plugin'
 *   step:         null | string                 question currently being asked
 *   messages:     [{ id, role: 'user' | 'assistant', text, at }]
 *   quickReplies: string[]
 *   brief:        { project, platform, direction, integrations, timeline, budget, company, contact: {name,email}|null, summary }
 *   readyForReview: boolean
 *   submission:   null | { ref, emailCopyTo }
 *   retry:        null | { type: 'message', text } | { type: 'submit' }
 * }
 */

import { emptyBrief } from '@sp-assistant/schema';

const STORAGE_KEY = 'sp-assistant:v1';

export function initialState() {
	return {
		version: 1,
		open: false,
		view: 'welcome',
		busy: null,
		topic: null,
		step: null,
		messages: [],
		quickReplies: [],
		brief: emptyBrief(),
		readyForReview: false,
		submission: null,
		retry: null,
	};
}

function load() {
	try {
		const raw = window.sessionStorage.getItem( STORAGE_KEY );
		if ( ! raw ) {
			return null;
		}
		const saved = JSON.parse( raw );
		if ( ! saved || saved.version !== 1 ) {
			return null;
		}
		// A request in flight can't survive a reload: resume in a safe state.
		if ( saved.busy ) {
			saved.busy = null;
			if ( saved.view === 'review' || saved.view === 'chat' ) {
				saved.view = saved.readyForReview ? 'review' : 'chat';
			}
		}
		return { ...initialState(), ...saved, brief: { ...emptyBrief(), ...saved.brief } };
	} catch ( e ) {
		return null;
	}
}

function save( state ) {
	try {
		window.sessionStorage.setItem( STORAGE_KEY, JSON.stringify( state ) );
	} catch ( e ) {
		// Private mode / storage full: the conversation just won't persist.
	}
}

export function createStore() {
	let state = load() || initialState();
	const listeners = new Set();

	return {
		getState: () => state,

		/** Read-only deep copy for the adapter, so it can't mutate UI state. */
		snapshot: () => JSON.parse( JSON.stringify( state ) ),

		/**
		 * @param {object|function} patch Partial state, or (state) => partial state.
		 */
		set( patch ) {
			const next = typeof patch === 'function' ? patch( state ) : patch;
			const prev = state;
			state = { ...state, ...next };
			save( state );
			listeners.forEach( ( fn ) => fn( state, prev ) );
		},

		/** Clear the conversation (keeps the overlay open/closed as it is). */
		reset() {
			this.set( { ...initialState(), open: state.open } );
		},

		subscribe( fn ) {
			listeners.add( fn );
			return () => listeners.delete( fn );
		},
	};
}
