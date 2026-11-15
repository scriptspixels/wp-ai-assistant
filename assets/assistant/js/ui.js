/**
 * Rendering + interaction. Reads state from the store, calls conversation actions.
 * No response logic lives here.
 */

import { TOPICS, TOPIC_KEYS, BRIEF_FIELDS, formatBriefValue } from '@sp-assistant/schema';
import { createDictation } from '@sp-assistant/dictation';
import { getAdapter } from '@sp-assistant/adapter';

const esc = ( s ) => String( s == null ? '' : s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
const reducedMotion = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

const ICON = {
	arrow: '<svg width="12" height="12" viewBox="0 0 13.5 13.5" fill="none" aria-hidden="true"><path d="M.75 6.75h12M6.75.75l6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
};

export function createUI( { root, store, conversation, config } ) {
	const icon = ( name ) => `${ config.iconsUrl }${ name }`;
	const person = config.contactName || 'Scripts + Pixels';
	const title = config.title || 'AI Assistant';
	const subtitle = config.subtitle || 'Ask a question';
	const description = config.description || 'Ask a question or tell me what you need. I can answer questions and help you put together an inquiry.';
	let lastFocus = null;
	let renderedIds = new Set();
	let recordingText = '';

	/* ------------------------------------------------------------------ *
	 * Skeleton
	 * ------------------------------------------------------------------ */
	root.innerHTML = `
	<div class="spa" role="dialog" aria-modal="true" aria-labelledby="spa-title" aria-describedby="spa-desc" hidden>
		<div class="spa__scroll">
			<div class="spa__layout">
				<button type="button" class="spa__back" data-action="close"><img src="${ icon( 'back.svg' ) }" alt="" width="24" height="24"><span>Back</span></button>
				<div class="spa__main">
					<header class="spa__intro">
						<h2 class="spa__title" id="spa-title">${ esc( title ) }</h2>
						<p class="spa__desc" id="spa-desc">${ esc( description ) }</p>
					</header>
					<section class="spa__panel" data-tone="default" aria-label="${ esc( title ) }">
						<div class="spa__head">
							<div class="spa__brand">
								<span class="spa__brand-icon"><img src="${ icon( 'sparkle-lg.svg' ) }" alt="" width="55" height="55"></span>
								<span class="spa__brand-text"><span class="spa__brand-name">${ esc( title ) }</span><span class="spa__brand-sub">${ esc( subtitle ) }</span></span>
							</div>
							<div class="spa__head-actions">
								<button type="button" class="spa__icon-btn" data-action="reset" aria-label="Restart conversation" title="Restart conversation"><img src="${ icon( 'restart.svg' ) }" alt="" width="24" height="24"></button>
								<button type="button" class="spa__icon-btn" data-action="close" aria-label="Close assistant" title="Close"><img src="${ icon( 'close.svg' ) }" alt="" width="24" height="24"></button>
							</div>
						</div>
						<hr class="spa__rule">
						<div class="spa__stage">
						<div class="spa__body" data-region="body"></div>
						<button type="button" class="spa__more" data-action="scroll-review" aria-label="Scroll down" hidden><span class="spa__more-icon">${ ICON.arrow }</span></button>
						<div class="spa__composer" data-region="composer">
							<div class="spa__replies" role="group" aria-label="Suggested replies" data-region="replies"></div>
							<form class="spa__input" data-region="form" novalidate>
								<label class="spa__sr" for="spa-message">Message the assistant</label>
								<textarea id="spa-message" class="spa__textarea" rows="1" placeholder="Type a message, or ask a question…" autocomplete="off" enterkeyhint="send"></textarea>
								<div class="spa__input-actions">
									<button type="button" class="spa__mic" data-action="mic" aria-label="Dictate a message" hidden><img src="${ icon( 'mic.svg' ) }" alt="" width="24" height="24"></button>
									<button type="submit" class="spa__send" aria-label="Send message" disabled><img src="${ icon( 'send.svg' ) }" alt="" width="22" height="22"></button>
								</div>
							</form>
							<div class="spa__recorder" data-region="recorder" hidden>
								<button type="button" class="spa__rec-cancel" data-action="rec-cancel" aria-label="Cancel dictation"><img src="${ icon( 'rec-cancel.svg' ) }" alt="" width="24" height="24"></button>
								<div class="spa__wave" aria-hidden="true">${ '<i></i>'.repeat( 64 ) }</div>
								<span class="spa__sr" data-region="rec-status" aria-live="polite"></span>
								<button type="button" class="spa__rec-btn" data-action="rec-stop" aria-label="Stop and edit"><img src="${ icon( 'rec-stop.svg' ) }" alt="" width="24" height="24"></button>
								<button type="button" class="spa__rec-send" data-action="rec-send" aria-label="Send dictated message"><img src="${ icon( 'rec-send.svg' ) }" alt="" width="24" height="24"></button>
							</div>
							<p class="spa__notice" data-region="notice" role="status" hidden></p>
						</div>
						</div>
						<hr class="spa__rule">
						<div class="spa__foot">
							<span data-region="foot-note">Prefer a traditional form?</span>
							<button type="button" class="spa__link" data-action="form" data-region="foot-form">Send a message</button>
							<button type="button" class="spa__link" data-action="review" data-region="foot-review" hidden>Review and send</button>
						</div>
						<div class="spa__dock" data-region="dock" hidden></div>
						<div class="spa__sr" aria-live="polite" data-region="status"></div>
					</section>
				</div>
			</div>
		</div>
	</div>`;

	const $ = ( sel ) => root.querySelector( sel );
	const dialog = $( '.spa' );
	const scroller = $( '.spa__scroll' );
	const panel = $( '.spa__panel' );
	const body = $( '[data-region="body"]' );
	const more = $( '.spa__more' );
	const composer = $( '[data-region="composer"]' );
	const replies = $( '[data-region="replies"]' );
	const form = $( '[data-region="form"]' );
	const input = $( '#spa-message' );
	const sendBtn = $( '.spa__send' );
	const micBtn = $( '.spa__mic' );
	const recorder = $( '[data-region="recorder"]' );
	const bars = Array.from( recorder.querySelectorAll( '.spa__wave i' ) );
	const notice = $( '[data-region="notice"]' );
	const statusRegion = $( '[data-region="status"]' );
	const dock = $( '[data-region="dock"]' );
	const footNote = $( '[data-region="foot-note"]' );
	const footForm = $( '[data-region="foot-form"]' );
	const footReview = $( '[data-region="foot-review"]' );
	const recStatus = $( '[data-region="rec-status"]' );

	/* ------------------------------------------------------------------ *
	 * Dictation
	 * ------------------------------------------------------------------ */
	const levels = new Array( bars.length ).fill( 0.1 );
	const dictation = createDictation( {
		getAdapter,
		onLevel( level ) {
			levels.shift();
			levels.push( Math.max( 0.1, level * ( 0.6 + Math.random() * 0.4 ) ) );
			bars.forEach( ( bar, i ) => ( bar.style.transform = `scaleY(${ levels[ i ].toFixed( 3 ) })` ) );
		},
		onText( text ) {
			recordingText = text;
		},
		onState( s ) {
			const recording = s !== 'idle';
			recorder.hidden = ! recording;
			form.hidden = recording;
			recorder.classList.toggle( 'is-transcribing', s === 'transcribing' );
			recStatus.textContent = s === 'recording' ? 'Recording. Speak now.' : s === 'transcribing' ? 'Transcribing…' : '';
			if ( recording ) {
				recorder.querySelector( '[data-action="rec-stop"]' ).focus();
			}
		},
		onError( kind ) {
			showNotice( kind === 'permission' ? 'Microphone access is blocked. Allow it in your browser settings to dictate.' : 'Dictation isn’t available right now — you can type instead.' );
		},
	} );
	micBtn.hidden = ! dictation.isSupported();

	// Shorter placeholder on phones (as in the mobile designs).
	const narrow = window.matchMedia( '(max-width: 767px)' );
	const setPlaceholder = () => ( input.placeholder = narrow.matches ? 'Type a message...' : 'Type a message, or ask a question…' );
	setPlaceholder();
	narrow.addEventListener( 'change', setPlaceholder );

	function showNotice( text ) {
		notice.textContent = text;
		notice.hidden = false;
		clearTimeout( showNotice.t );
		showNotice.t = setTimeout( () => ( notice.hidden = true ), 6000 );
	}

	/* ------------------------------------------------------------------ *
	 * Views
	 * ------------------------------------------------------------------ */
	function viewWelcome() {
		return `<div class="spa__welcome">
			<h3 class="spa__h3" tabindex="-1">What can we help you with?</h3>
			<div class="spa__topics">
				${ TOPIC_KEYS.map( ( k ) => `<button type="button" class="spa__topic" data-topic="${ k }"><img src="${ icon( TOPICS[ k ].icon ) }" alt="" width="24" height="24"><span>${ esc( TOPICS[ k ].label ) }<img src="${ icon( 'arrow-sm.svg' ) }" alt="" width="16" height="16"></span></button>` ).join( '' ) }
			</div>
		</div>`;
	}

	function messageHtml( m ) {
		if ( m.role === 'user' ) {
			return `<li class="spa__msg spa__msg--user" data-id="${ esc( m.id ) }"><span class="spa__sr">You said:</span><p>${ esc( m.text ) }</p></li>`;
		}
		return `<li class="spa__msg spa__msg--assistant" data-id="${ esc( m.id ) }"><img src="${ icon( 'sparkle-msg.svg' ) }" alt="" width="24" height="24"><span class="spa__sr">Assistant:</span><p>${ esc( m.text ) }</p></li>`;
	}

	function ensureChat() {
		if ( body.dataset.view === 'chat' ) {
			return;
		}
		body.dataset.view = 'chat';
		renderedIds = new Set();
		body.innerHTML = `<ol class="spa__log" role="log" aria-live="polite" aria-relevant="additions" aria-label="Conversation"></ol>`;
	}

	function syncMessages( state ) {
		const log = body.querySelector( '.spa__log' );
		const shouldStick = log && body.scrollHeight - body.scrollTop - body.clientHeight < 140;
		state.messages.forEach( ( m ) => {
			if ( ! renderedIds.has( m.id ) ) {
				log.insertAdjacentHTML( 'beforeend', messageHtml( m ) );
				renderedIds.add( m.id );
			}
		} );
		let thinking = log.querySelector( '.spa__thinking' );
		if ( state.busy === 'thinking' && ! thinking ) {
			log.insertAdjacentHTML( 'beforeend', `<li class="spa__thinking" aria-hidden="true"><img src="${ icon( 'thinking.svg' ) }" alt="" width="24" height="24"><span>Thinking through your project…</span></li>` );
		} else if ( state.busy !== 'thinking' && thinking ) {
			thinking.remove();
		}
		if ( shouldStick !== false ) {
			scrollToEnd();
		}
	}

	function scrollToEnd() {
		requestAnimationFrame( () => body.scrollTo( { top: body.scrollHeight, behavior: reducedMotion() ? 'auto' : 'smooth' } ) );
	}

	function syncReviewHint() {
		const remaining = body.scrollHeight - body.scrollTop - body.clientHeight;
		more.hidden = panel.dataset.view !== 'review' || remaining <= 16;
	}

	body.addEventListener( 'scroll', syncReviewHint, { passive: true } );
	if ( 'ResizeObserver' in window ) {
		new ResizeObserver( syncReviewHint ).observe( body );
	}

	function reviewActions( state ) {
		const sending = state.busy === 'submitting';
		return `<div class="spa__actions">
			<button type="button" class="spa__btn spa__btn--solid" data-action="confirm" ${ sending ? 'disabled aria-busy="true"' : '' }>${ sending ? 'Sending…' : `Confirm &amp; send ${ ICON.arrow }` }</button>
			<button type="button" class="spa__btn spa__btn--ghost" data-action="continue" ${ sending ? 'disabled' : '' }>Continue the conversation</button>
		</div>`;
	}

	function viewReview( state ) {
		const rows = BRIEF_FIELDS.map( ( f ) => ( { label: ( f.labels && f.labels[ state.topic ] ) || f.label, value: formatBriefValue( f.key, state.brief[ f.key ] ) } ) ).filter( ( r ) => r.value );
		return `<div class="spa__review">
			<div class="spa__review-head"><p class="spa__eyebrow">Review</p><h3 class="spa__h3" tabindex="-1">Here's what I'll send ${ esc( person ) }</h3></div>
			<dl class="spa__dl">${ rows.map( ( r ) => `<div><dt>${ esc( r.label ) }</dt><dd>${ esc( r.value ) }</dd></div>` ).join( '' ) }</dl>
			${ state.brief.summary ? `<div class="spa__summary"><p class="spa__dt">Summary</p><p>${ esc( state.brief.summary ) }</p></div>` : '' }
			<p class="spa__disclaimer">This brief goes straight to Scripts + Pixels. The assistant can’t commit to pricing, timelines or contractual terms — ${ esc( person ) } will follow up.</p>
		</div>`;
	}

	function viewStatus( state ) {
		const views = {
			sent: {
				icon: `<img src="${ icon( 'status-sent.svg' ) }" alt="" width="26" height="26">`,
				title: `Brief has been sent to ${ person }`,
				meta: state.submission && state.submission.ref ? `Sent · Ref ${ state.submission.ref }` : 'Sent',
				text: state.submission && state.submission.emailCopyTo
					? `I’ve emailed a copy to <a href="mailto:${ esc( state.submission.emailCopyTo ) }">${ esc( state.submission.emailCopyTo ) }</a>. ${ esc( person ) } replies to new briefs within 1–2 business days usually sooner.`
					: `${ esc( person ) } replies to new briefs within 1–2 business days usually sooner.`,
				actions: '',
			},
			error: {
				icon: `<img src="${ icon( 'error-x.svg' ) }" alt="" width="32" height="32">`,
				title: `Brief couldn’t be sent to ${ person }`,
				text: 'The assistant service didn’t respond. Your conversation and<br> brief are still here.',
				actions: true,
			},
			unavailable: {
				icon: `<img src="${ icon( 'status-warning.svg' ) }" alt="" width="24" height="24">`,
				title: 'Assistant unavailable',
				text: 'The AI service isn’t responding right now. The traditional form reaches the same inbox.',
				actions: true,
			},
		};
		const v = views[ state.view ];
		return `<div class="spa__status spa__status--${ state.view }">
			<span class="spa__status-icon">${ v.icon }</span>
			<h3 class="spa__status-title" tabindex="-1">${ esc( v.title ) }</h3>
			${ v.meta ? `<p class="spa__status-meta">${ esc( v.meta ) }</p>` : '' }
			<p class="spa__status-text">${ v.text }</p>
			${ v.actions ? `<div class="spa__actions spa__actions--sm"><button type="button" class="spa__btn spa__btn--solid" data-action="retry">Try Again ${ ICON.arrow }</button><button type="button" class="spa__btn spa__btn--ghost" data-action="form">Use the form</button></div>` : '' }
		</div>`;
	}

	/* ------------------------------------------------------------------ *
	 * Render
	 * ------------------------------------------------------------------ */
	function render( state, prev = {} ) {
		dialog.hidden = ! state.open;
		const tone = { sent: 'success', error: 'error', unavailable: 'warning' }[ state.view ] || 'default';
		panel.dataset.tone = tone;
		panel.dataset.view = state.view;
		panel.toggleAttribute( 'data-busy', !! state.busy );
		// Greeting pulse on open. It holds at zero once done; the attribute stays until the first busy
		// state or close, so removing it can't make the glow flash and the pulse can't replay.
		if ( state.open && ! prev.open && ! reducedMotion() ) {
			panel.setAttribute( 'data-greet', '' );
		} else if ( ! state.open || state.busy ) {
			panel.removeAttribute( 'data-greet' );
		}

		const viewChanged = state.view !== prev.view || ( state.view === 'review' && state.busy !== prev.busy ) || state.view !== body.dataset.view;
		if ( state.view === 'chat' ) {
			ensureChat();
			syncMessages( state );
		} else if ( viewChanged ) {
			body.dataset.view = state.view;
			body.innerHTML = state.view === 'welcome' ? viewWelcome() : state.view === 'review' ? viewReview( state ) : viewStatus( state );
			// Start new views at the top, cancelling any smooth scroll still running from the chat.
			body.scrollTo( { top: 0, behavior: 'instant' } );
			requestAnimationFrame( () => {
				body.scrollTo( { top: 0, behavior: 'instant' } );
				syncReviewHint();
			} );
		}

		// Review actions stay pinned; the traditional-form link is for the other steps.
		if ( state.view === 'review' ) {
			if ( viewChanged ) {
				dock.innerHTML = reviewActions( state );
			}
			dock.hidden = false;
		} else if ( ! dock.hidden ) {
			dock.hidden = true;
			dock.innerHTML = '';
			more.hidden = true;
		}
		if ( state.view === 'review' ) {
			requestAnimationFrame( syncReviewHint );
		}

		// Composer: only while chatting.
		const showComposer = state.view === 'welcome' || state.view === 'chat';
		composer.hidden = ! showComposer;
		composer.classList.toggle( 'is-welcome', state.view === 'welcome' );
		replies.innerHTML = state.view === 'chat' && ! state.busy ? state.quickReplies.map( ( r ) => `<button type="button" class="spa__chip" data-reply="${ esc( r ) }">${ esc( r ) }</button>` ).join( '' ) : '';
		replies.hidden = ! replies.innerHTML;
		updateSendState( state );

		const canSend = !!( state.brief.contact && String( state.brief.contact.email || '' ).trim() && String( state.brief.project || '' ).trim() );
		const offerReview = state.view === 'chat' && canSend;
		footNote.textContent = offerReview ? 'Done chatting?' : 'Prefer a traditional form?';
		footForm.hidden = offerReview;
		footReview.hidden = ! offerReview;

		// Announcements + focus on view changes.
		if ( state.busy === 'thinking' && prev.busy !== 'thinking' ) {
			statusRegion.textContent = 'Assistant is thinking…';
		} else if ( ! state.busy && prev.busy ) {
			statusRegion.textContent = '';
		}
		if ( state.open && prev.view && state.view !== prev.view && state.view !== 'chat' ) {
			const heading = body.querySelector( '[tabindex="-1"]' );
			heading && heading.focus( { preventScroll: true } );
		}
	}

	function updateSendState( state = store.getState() ) {
		const empty = ! input.value.trim();
		sendBtn.disabled = empty || !! state.busy;
		form.classList.toggle( 'is-busy', !! state.busy );
		input.disabled = state.busy === 'submitting';
	}

	function autoGrow() {
		input.style.height = 'auto';
		input.style.height = `${ Math.min( input.scrollHeight, 134 ) }px`;
	}

	/* ------------------------------------------------------------------ *
	 * Open / close + focus management
	 * ------------------------------------------------------------------ */
	function open( { focusInput = true } = {} ) {
		if ( store.getState().open ) {
			return;
		}
		lastFocus = document.activeElement;
		store.set( { open: true } );
		document.documentElement.classList.add( 'spa-open' );
		setBackgroundInert( true );
		requestAnimationFrame( () => {
			scroller.scrollTop = 0;
			if ( focusInput && ! composer.hidden ) {
				input.focus( { preventScroll: true } );
			} else {
				( body.querySelector( '[tabindex="-1"]' ) || panel.querySelector( 'button' ) ).focus( { preventScroll: true } );
			}
			if ( store.getState().view === 'chat' ) {
				body.scrollTop = body.scrollHeight;
			}
		} );
	}

	function close() {
		dictation.cancel();
		store.set( { open: false } );
		document.documentElement.classList.remove( 'spa-open' );
		setBackgroundInert( false );
		const fallback = document.querySelector( '[data-sp-assistant-open]' );
		const target = lastFocus && lastFocus !== document.body && document.contains( lastFocus ) ? lastFocus : fallback;
		target && target.focus( { preventScroll: true } );
	}

	function setBackgroundInert( on ) {
		Array.from( document.body.children ).forEach( ( el ) => {
			if ( el === root || el.tagName === 'SCRIPT' ) {
				return;
			}
			if ( on ) {
				el.setAttribute( 'inert', '' );
			} else {
				el.removeAttribute( 'inert' );
			}
		} );
	}

	function focusables() {
		return Array.from( dialog.querySelectorAll( 'button:not([disabled]), [href], textarea:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])' ) ).filter( ( el ) => el.offsetParent !== null );
	}

	/* ------------------------------------------------------------------ *
	 * Events
	 * ------------------------------------------------------------------ */
	function sendFromInput() {
		const text = input.value.trim();
		if ( ! text || store.getState().busy ) {
			return;
		}
		input.value = '';
		autoGrow();
		updateSendState();
		conversation.send( text );
	}

	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		sendFromInput();
	} );

	input.addEventListener( 'input', () => {
		autoGrow();
		updateSendState();
	} );

	input.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Enter' && ! e.shiftKey && ! e.isComposing ) {
			e.preventDefault();
			sendFromInput();
		}
	} );

	const keyboardFocus = ( e ) => ( e.detail === 0 ? input.focus( { preventScroll: true } ) : document.activeElement && document.activeElement.blur() );

	// Keep the textarea focused while pressing the mic, so the button doesn't disappear mid-click.
	micBtn.addEventListener( 'pointerdown', ( e ) => e.preventDefault() );

	dialog.addEventListener( 'click', async ( e ) => {
		const topic = e.target.closest( '[data-topic]' );
		if ( topic ) {
			conversation.chooseTopic( topic.dataset.topic );
			keyboardFocus( e );
			return;
		}
		const chip = e.target.closest( '[data-reply]' );
		if ( chip ) {
			conversation.quickReply( chip.dataset.reply );
			keyboardFocus( e );
			return;
		}
		const btn = e.target.closest( '[data-action]' );
		if ( ! btn ) {
			return;
		}
		switch ( btn.dataset.action ) {
			case 'close':
				close();
				break;
			case 'reset':
				dictation.cancel();
				conversation.reset();
				input.value = '';
				autoGrow();
				requestAnimationFrame( () => input.focus( { preventScroll: true } ) );
				statusRegion.textContent = 'Conversation restarted.';
				break;
			case 'form':
				close();
				document.dispatchEvent( new CustomEvent( 'sp-assistant:open-form' ) );
				break;
			case 'confirm':
				conversation.confirm();
				break;
			case 'continue':
				conversation.continueConversation();
				requestAnimationFrame( () => input.focus( { preventScroll: true } ) );
				break;
			case 'scroll-review':
				body.scrollBy( { top: Math.round( body.clientHeight * 0.75 ), behavior: reducedMotion() ? 'auto' : 'smooth' } );
				break;
			case 'review':
				conversation.review();
				break;
			case 'retry':
				conversation.retry();
				break;
			case 'mic':
				dictation.start();
				break;
			case 'rec-cancel':
				dictation.cancel();
				input.focus( { preventScroll: true } );
				break;
			case 'rec-stop': {
				const text = await dictation.stop();
				const merged = [ input.value.trim(), text || recordingText ].filter( Boolean ).join( ' ' );
				input.value = merged;
				recordingText = '';
				autoGrow();
				updateSendState();
				input.focus( { preventScroll: true } );
				input.setSelectionRange( input.value.length, input.value.length );
				break;
			}
			case 'rec-send': {
				const text = ( await dictation.stop() ) || recordingText;
				recordingText = '';
				const merged = [ input.value.trim(), text ].filter( Boolean ).join( ' ' );
				input.value = '';
				autoGrow();
				input.focus( { preventScroll: true } );
				if ( merged ) {
					conversation.send( merged );
				} else {
					showNotice( 'I didn’t catch that — try again or type your message.' );
				}
				break;
			}
		}
	} );

	dialog.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' ) {
			e.preventDefault();
			if ( dictation.getState() !== 'idle' ) {
				dictation.cancel();
				input.focus( { preventScroll: true } );
			} else {
				close();
			}
			return;
		}
		if ( e.key === 'Tab' ) {
			const items = focusables();
			if ( ! items.length ) {
				return;
			}
			const first = items[ 0 ];
			const last = items[ items.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	} );

	// Mobile: keep the composer above the on-screen keyboard.
	if ( window.visualViewport ) {
		const fit = () => dialog.style.setProperty( '--spa-vh', `${ window.visualViewport.height }px` );
		window.visualViewport.addEventListener( 'resize', fit );
		fit();
	}

	store.subscribe( render );
	render( store.getState() );
	if ( store.getState().open ) {
		// Restored from a refresh while open.
		store.set( { open: false } );
		open();
	}

	return { open, close };
}
