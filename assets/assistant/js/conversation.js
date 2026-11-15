/**
 * Conversation controller: every user action goes through here.
 * It updates the frontend-owned state and calls the adapter — the UI only renders.
 */

import { getAdapter } from '@sp-assistant/adapter';
import { TOPICS, emptyBrief } from '@sp-assistant/schema';

let idCounter = 0;
const newId = () => `m${ Date.now().toString( 36 ) }${ ( idCounter++ ).toString( 36 ) }`;

/** Merge a brief patch from the adapter; only known fields, never wipes with undefined. */
function mergeBrief( brief, patch ) {
	if ( ! patch || typeof patch !== 'object' ) {
		return brief;
	}
	const next = { ...brief };
	Object.keys( emptyBrief() ).forEach( ( key ) => {
		if ( patch[ key ] !== undefined ) {
			next[ key ] = patch[ key ];
		}
	} );
	return next;
}

/** Text shown in the conversation when a visitor hits a rate limit. */
function limitMessage( error ) {
	const text = error && typeof error.message === 'string' ? error.message.trim() : '';
	return text || 'Please try again later, or use the contact form.';
}

function normaliseResponse( res ) {
	const r = res && typeof res === 'object' ? res : {};
	const messages = Array.isArray( r.messages ) ? r.messages : r.text ? [ { text: r.text } ] : [];
	return {
		messages: messages.map( ( m ) => ( typeof m === 'string' ? { text: m } : m ) ).filter( ( m ) => m && m.text ),
		quickReplies: Array.isArray( r.quickReplies ) ? r.quickReplies.filter( Boolean ).map( String ) : [],
		briefPatch: r.briefPatch || null,
		step: r.step === undefined ? undefined : r.step,
		topic: r.topic && TOPICS[ r.topic ] ? r.topic : undefined,
		readyForReview: !! r.readyForReview,
	};
}

export function createConversation( store ) {
	let inFlight = false;

	async function ask( text, { addUserMessage = true } = {} ) {
		const message = String( text || '' ).trim();
		if ( ! message || inFlight ) {
			return;
		}
		inFlight = true;

		store.set( ( s ) => ( {
			view: 'chat',
			busy: 'thinking',
			quickReplies: [],
			retry: null,
			messages: addUserMessage ? [ ...s.messages, { id: newId(), role: 'user', text: message, at: Date.now() } ] : s.messages,
		} ) );

		try {
			const res = normaliseResponse( await getAdapter().sendMessage( message, store.snapshot() ) );
			store.set( ( s ) => {
				const brief = mergeBrief( s.brief, res.briefPatch );
				const alreadySendable = !!( s.brief.contact && String( s.brief.contact.email || '' ).trim() && String( s.brief.project || '' ).trim() );
				// Review is the only way to send a brief or an inquiry, so a later reply cannot stay in chat.
				const showReview = res.readyForReview || alreadySendable;
				return {
					busy: null,
					topic: res.topic !== undefined ? res.topic : s.topic,
					step: res.step !== undefined ? res.step : s.step,
					brief,
					messages: [ ...s.messages, ...res.messages.map( ( m ) => ( { id: newId(), role: 'assistant', text: String( m.text ), at: Date.now() } ) ) ],
					quickReplies: showReview ? [] : res.quickReplies,
					readyForReview: showReview,
					view: showReview ? 'review' : 'chat',
				};
			} );
		} catch ( error ) {
			if ( 429 === error.status ) {
				store.set( ( s ) => ( {
					busy: null,
					view: 'chat',
					messages: [ ...s.messages, { id: newId(), role: 'assistant', text: limitMessage( error ), at: Date.now() } ],
				} ) );
			} else {
				store.set( { busy: null, view: 'unavailable', retry: { type: 'message', text: message } } );
			}
			if ( window.console ) {
				window.console.warn( '[S+P Assistant] sendMessage failed:', error );
			}
		} finally {
			inFlight = false;
		}
	}

	return {
		/** Welcome card. */
		chooseTopic( key ) {
			const topic = TOPICS[ key ];
			if ( ! topic ) {
				return;
			}
			store.set( ( s ) => ( { topic: key, step: null, brief: { ...s.brief, project: topic.label } } ) );
			return ask( topic.label );
		},

		/** Typed or dictated message. */
		send( text ) {
			return ask( text );
		},

		/** Suggested reply chip. */
		quickReply( text ) {
			return ask( text );
		},

		/** Back from the review to keep chatting. */
		continueConversation() {
			store.set( ( s ) => ( {
				view: 'chat',
				readyForReview: false,
				quickReplies: [],
				messages: [ ...s.messages, { id: newId(), role: 'assistant', text: 'Sure — what would you like to add or change?', at: Date.now() } ],
			} ) );
		},

		/** Show the review again (e.g. after continuing). */
		review() {
			store.set( { view: 'review', readyForReview: true } );
		},

		/** Confirm & send. */
		async confirm() {
			if ( inFlight ) {
				return;
			}
			inFlight = true;
			store.set( { busy: 'submitting', retry: null } );
			try {
				const res = ( await getAdapter().submitBrief( store.snapshot().brief, store.snapshot() ) ) || {};
				store.set( { busy: null, view: 'sent', submission: { ref: res.ref || '', emailCopyTo: res.emailCopyTo || '' } } );
			} catch ( error ) {
				if ( 429 === error.status ) {
					store.set( ( s ) => ( {
						busy: null,
						view: 'chat',
						messages: [ ...s.messages, { id: newId(), role: 'assistant', text: limitMessage( error ), at: Date.now() } ],
					} ) );
				} else {
					store.set( { busy: null, view: 'error', retry: { type: 'submit' } } );
				}
				if ( window.console ) {
					window.console.warn( '[S+P Assistant] submitBrief failed:', error );
				}
			} finally {
				inFlight = false;
			}
		},

		/** "Try again" on the error / unavailable states. */
		retry() {
			const { retry } = store.getState();
			if ( ! retry ) {
				store.set( { view: store.getState().messages.length ? 'chat' : 'welcome' } );
				return;
			}
			if ( retry.type === 'submit' ) {
				store.set( { view: 'review' } );
				return this.confirm();
			}
			return ask( retry.text, { addUserMessage: false } );
		},

		/** Restart button. */
		reset() {
			store.reset();
		},

		isBusy: () => inFlight,
	};
}
