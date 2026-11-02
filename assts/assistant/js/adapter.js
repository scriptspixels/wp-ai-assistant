/**
 * S+P Assistant — response adapter (THE integration point).
 *
 * The UI never talks to an AI model directly. It only calls the functions below.
 * Today they are backed by the mock in ./mock.js. To go live, replace `mockAdapter`
 * with an object that calls your API — the UI and state handling stay unchanged.
 *
 * ---------------------------------------------------------------------------
 * sendMessage( message, conversationState ) → Promise<AssistantResponse>
 *
 *   message            string  What the visitor typed, dictated or picked as a quick reply.
 *   conversationState  object  Read-only snapshot of the frontend state (see store.js):
 *                              { topic, step, messages, brief, ... }
 *
 *   AssistantResponse {
 *     messages:       [{ text: string }]     Assistant message(s) to show, in order.
 *     quickReplies?:  string[]               Suggested replies (empty/omitted = none).
 *     briefPatch?:    Partial<Brief>         Fields learned from this turn (merged by the frontend).
 *     step?:          string | null          The question the assistant is now asking (free-form key).
 *     topic?:         string                 Set/override the detected topic key.
 *     readyForReview?: boolean               true → the UI shows "Here's what I'll send".
 *   }
 *
 *   Throw (or reject) to show the "Assistant unavailable" state. The visitor's message
 *   stays in the conversation and "Try again" re-sends it.
 *
 * submitBrief( brief, conversationState ) → Promise<{ ref: string, emailCopyTo?: string }>
 *
 *   Called on "Confirm & send". Throw/reject to show "Brief couldn't be sent".
 *
 * transcribe?( audioBlob ) → Promise<string>                         (optional)
 *
 *   If provided, the mic records audio and sends it here for server-side speech-to-text.
 *   If omitted, the browser's built-in dictation (Web Speech API) is used where available.
 * ---------------------------------------------------------------------------
 *
 * Brief (frontend-owned; keys are free-form, these are the ones the UI labels):
 *   { project, platform, direction, integrations, timeline, budget, company, contact, summary }
 *   contact = { name, email }
 */

import { mockAdapter } from '@sp-assistant/mock';

let adapter = mockAdapter;

/**
 * Swap the adapter at runtime, e.g. from another script:
 *   window.SPAssistant.setAdapter( { sendMessage, submitBrief, transcribe } )
 *
 * @param {object} next Adapter implementing sendMessage + submitBrief (+ optional transcribe).
 */
export function setAdapter( next ) {
	if ( ! next || typeof next.sendMessage !== 'function' || typeof next.submitBrief !== 'function' ) {
		throw new Error( 'SPAssistant adapter needs sendMessage() and submitBrief().' );
	}
	adapter = next;
}

export function getAdapter() {
	return adapter;
}

/** Error type an adapter can throw to signal the AI service is down. */
export class AssistantUnavailableError extends Error {
	constructor( message = 'Assistant unavailable' ) {
		super( message );
		this.name = 'AssistantUnavailableError';
	}
}

const SUBMISSION_KEY = 'sp-assistant:submission-id';

/** RFC 4122 v4 UUID. crypto.randomUUID() needs HTTPS, which local sites may not have. */
function uuid() {
	const b = window.crypto.getRandomValues( new Uint8Array( 16 ) );
	b[ 6 ] = ( b[ 6 ] & 0x0f ) | 0x40;
	b[ 8 ] = ( b[ 8 ] & 0x3f ) | 0x80;
	const h = Array.from( b, ( x ) => x.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	return `${ h.slice( 0, 8 ) }-${ h.slice( 8, 12 ) }-${ h.slice( 12, 16 ) }-${ h.slice( 16, 20 ) }-${ h.slice( 20 ) }`;
}

/**
 * One ID per brief, kept in sessionStorage so a retry (even after a reload) can't create a
 * duplicate. Tied to the conversation's first message, so a restarted conversation gets a new ID.
 * Cleared once the brief is accepted.
 *
 * @param {object} state Conversation snapshot.
 */
function submissionId( state ) {
	const conversation = ( state.messages[ 0 ] && state.messages[ 0 ].id ) || '';
	try {
		const saved = JSON.parse( window.sessionStorage.getItem( SUBMISSION_KEY ) || 'null' );
		if ( saved && saved.conversation === conversation && saved.id ) {
			return saved.id;
		}
		const id = uuid();
		window.sessionStorage.setItem( SUBMISSION_KEY, JSON.stringify( { conversation, id } ) );
		return id;
	} catch ( e ) {
		return uuid();
	}
}

function clearSubmissionId() {
	try {
		window.sessionStorage.removeItem( SUBMISSION_KEY );
	} catch ( e ) {
		// Storage unavailable: nothing to clear.
	}
}

async function postJson( url, body ) {
	const res = await window.fetch( url, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		credentials: 'omit',
		body: JSON.stringify( body ),
	} );
	const data = await res.json().catch( () => null );
	if ( ! res.ok || ! data ) {
		const error = new Error( ( data && data.message ) || `Request failed (${ res.status })` );
		error.status = res.status;
		throw error;
	}
	return data;
}

/**
 * Adapter backed by the sp-ai-assistant plugin's REST API.
 *
 * @param {string} restUrl Base URL, e.g. https://example.com/wp-json/sp-ai-assistant/v1/
 */
export function createRestAdapter( restUrl ) {
	return {
		sendMessage( message, state ) {
			return postJson( `${ restUrl }message`, {
				message,
				state: { topic: state.topic, step: state.step, brief: state.brief, messages: state.messages },
			} );
		},

		async submitBrief( brief, state ) {
			const data = await postJson( `${ restUrl }submit`, {
				submissionId: submissionId( state ),
				brief,
				state: { topic: state.topic, messages: state.messages },
			} );
			clearSubmissionId();
			return { ref: data.ref };
		},
	};
}
