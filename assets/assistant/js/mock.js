/**
 * Mocked assistant so the whole experience can be demonstrated without an AI model.
 * Implements the adapter contract documented in ./adapter.js.
 *
 * Demo switches (add to the page URL):
 *   ?assistant=unavailable   every message fails  → "Assistant unavailable"
 *   ?assistant=submit-error  first "Confirm & send" fails → "Brief couldn't be sent"
 *   ?assistant=fast          no artificial "thinking" delay
 */

import { TOPICS, TOPIC_KEYS } from '@sp-assistant/schema';

const params = new URLSearchParams( window.location.search );
const DEMO = params.get( 'assistant' ) || '';
let submitFailuresLeft = DEMO === 'submit-error' ? 1 : 0;

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, DEMO === 'fast' ? 0 : ms ) );
const thinkTime = ( text ) => 650 + Math.min( 900, text.length * 6 );

/* Conversation scripts per topic. Each step asks one question and fills one brief field. */
const COMMON_TAIL = [
	{ key: 'timeline', field: 'timeline', ask: 'When would you ideally like this live?', replies: [ 'ASAP', '1–3 months', '3–6 months', 'Flexible' ] },
	{ key: 'budget', field: 'budget', ask: 'Do you have a rough budget range in mind? A ballpark is fine.', replies: [ 'Under $10k', '$10k–$25k', '$25k–$50k', '$50k+', 'Not sure yet' ] },
	{ key: 'company', field: 'company', ask: 'What’s the name of your company or organisation?', replies: [ 'Agency', 'In-house team', 'Freelancer', 'Just me' ] },
	{ key: 'contact', field: 'contact', ask: 'Who should Scripts + Pixels reply to? Your name and email work best.', replies: [] },
	{ key: 'summary', field: 'summary', ask: 'Last one — in a sentence or two, what would make this project a success for you?', replies: [ 'Skip' ] },
];

const FLOWS = {
	development: {
		intro: 'A build, good place to start.',
		steps: [
			{ key: 'platform', field: 'platform', ask: 'What platform or stack are you working with today?', replies: [ 'WordPress', 'Shopify', 'Custom / other', 'Starting from scratch' ] },
			{ key: 'direction', field: 'direction', ask: 'And where do you want to take it, keep the current platform, go headless, or a full rebuild?', replies: [ 'Keep current platform', 'Full rebuild', 'Still deciding' ] },
			{ key: 'integrations', field: 'integrations', ask: 'Any integrations it needs to talk to — CRM, payments, analytics, an API?', replies: [ 'CRM', 'Payments', 'Analytics', 'None yet' ] },
			...COMMON_TAIL,
		],
	},
	automation: {
		intro: 'AI and automation, love it.',
		steps: [
			{ key: 'platform', field: 'platform', ask: 'Where does the work happen today — which tools or systems are involved?', replies: [ 'WordPress', 'Google Workspace', 'HubSpot / CRM', 'Custom app' ] },
			{ key: 'direction', field: 'direction', ask: 'What would you like AI to take off your plate?', replies: [ 'Content workflows', 'Lead intake', 'Customer support', 'Internal ops' ] },
			{ key: 'integrations', field: 'integrations', ask: 'Do you already use an AI provider or should we recommend one?', replies: [ 'OpenAI', 'Anthropic', 'Recommend one', 'Not sure' ] },
			...COMMON_TAIL,
		],
	},
	analytics: {
		intro: 'Measurement done right makes everything else easier.',
		steps: [
			{ key: 'platform', field: 'platform', ask: 'Which analytics and tag setup do you have today?', replies: [ 'GA4 + GTM', 'GA4 only', 'Other tools', 'Nothing yet' ] },
			{ key: 'direction', field: 'direction', ask: 'What’s the main goal — fix tracking, add conversions, or a full audit?', replies: [ 'Fix tracking', 'Conversion tracking', 'Full audit' ] },
			{ key: 'integrations', field: 'integrations', ask: 'Any ad or marketing platforms that need data too?', replies: [ 'Google Ads', 'Meta', 'LinkedIn', 'None yet' ] },
			...COMMON_TAIL,
		],
	},
	plugin: {
		intro: 'Happy to help with that.',
		steps: [
			{ key: 'platform', field: 'platform', ask: 'Which plugin is this about?', replies: [ 'Direct Answer', 'Easy DataLayer Manager', 'MotionPlayer for Rive', 'Something else' ] },
			{ key: 'direction', field: 'direction', ask: 'Is it a bug, a setup question, or a feature request?', replies: [ 'Bug', 'Setup question', 'Feature request', 'Licensing' ] },
			{ key: 'integrations', field: 'integrations', ask: 'Which WordPress and PHP versions are you on, roughly?', replies: [ 'Latest versions', 'Not sure' ] },
			{ key: 'company', field: 'company', ask: 'What’s the site or company name?', replies: [] },
			{ key: 'contact', field: 'contact', ask: 'Who should Scripts + Pixels reply to? Your name and email work best.', replies: [] },
			{ key: 'summary', field: 'summary', ask: 'Briefly, what’s happening? Steps to reproduce help a lot.', replies: [ 'Skip' ] },
		],
	},
};

/* Questions about Scripts + Pixels the mock can answer at any point. */
const FAQ = [
	{ match: /\b(price|pricing|cost|rate|how much|quote)\b/i, answer: 'Every project is scoped individually, so I can’t quote here — but a clear brief gets you an accurate estimate from Scripts + Pixels quickly.' },
	{ match: /\b(who|danny|team|studio|about)\b/i, answer: 'Scripts + Pixels is an independent software studio in Los Angeles. It builds WordPress plugins, AI workflows, and analytics, with architecture-level thinking.' },
	{ match: /\b(how long|timeline|turnaround|reply|respond)\b/i, answer: 'Scripts + Pixels replies to new briefs within 1–2 business days, usually sooner. Project timelines depend on scope.' },
	{ match: /\b(service|services|offer|do you do|can you)\b/i, answer: 'Development projects, AI + automation, analytics + MarTech, and support for the S+P plugins.' },
	{ match: /\b(plugin|plugins)\b/i, answer: 'The studio makes Direct Answer, Easy DataLayer Manager and MotionPlayer for Rive.' },
];

const EMAIL = /[^\s@]+@[^\s@]+\.[^\s@]{2,}/;

function detectTopic( text ) {
	const t = text.toLowerCase();
	if ( /plugin|direct answer|datalayer|motionplayer|rive|bug|licen/.test( t ) ) {
		return 'plugin';
	}
	if ( /\bai\b|automat|llm|chatbot|gpt|agent/.test( t ) ) {
		return 'automation';
	}
	if ( /analytic|ga4|gtm|tracking|tag|martech|conversion/.test( t ) ) {
		return 'analytics';
	}
	if ( /site|website|build|develop|wordpress|shopify|app|redesign|rebuild/.test( t ) ) {
		return 'development';
	}
	return null;
}

function isQuestion( text ) {
	return /\?\s*$/.test( text ) || /^(who|what|how|why|when|where|do|does|can|is|are)\b/i.test( text.trim() );
}

function stepAfter( flow, key ) {
	const i = flow.steps.findIndex( ( s ) => s.key === key );
	return flow.steps[ i + 1 ] || null;
}

function ask( step ) {
	return { text: step.ask, replies: step.replies };
}

/**
 * @param {string} message
 * @param {object} state  Read-only conversation snapshot.
 */
async function sendMessage( message, state ) {
	const text = String( message || '' ).trim();
	await wait( thinkTime( text ) );

	if ( DEMO === 'unavailable' ) {
		throw new Error( 'Mock: assistant unavailable' );
	}

	// Topic chosen from the welcome cards (the UI sends the card label).
	const cardTopic = TOPIC_KEYS.find( ( k ) => TOPICS[ k ].label.toLowerCase() === text.toLowerCase() );
	let topic = state.topic || cardTopic || null;

	// No topic yet: try to infer it, or answer and offer the topics.
	if ( ! topic ) {
		const faq = FAQ.find( ( f ) => f.match.test( text ) );
		topic = detectTopic( text );
		if ( ! topic ) {
			return {
				messages: [ { text: faq ? faq.answer : 'Happy to help. Which of these is closest to what you need?' } ],
				quickReplies: TOPIC_KEYS.map( ( k ) => TOPICS[ k ].label ),
				step: null,
			};
		}
		const first = FLOWS[ topic ].steps[ 0 ];
		return {
			topic,
			briefPatch: { project: TOPICS[ topic ].label },
			messages: [ ...( faq ? [ { text: faq.answer } ] : [] ), { text: `${ FLOWS[ topic ].intro } ${ first.ask }` } ],
			quickReplies: first.replies,
			step: first.key,
		};
	}

	const flow = FLOWS[ topic ];

	// After "Continue the conversation": treat the message as an addition/correction.
	if ( ! state.step && state.brief && state.brief.contact ) {
		const faqAfter = FAQ.find( ( f ) => f.match.test( text ) );
		if ( faqAfter && isQuestion( text ) ) {
			return { messages: [ { text: faqAfter.answer } ], quickReplies: [], step: null };
		}
		const summary = [ state.brief.summary, text ].filter( Boolean ).join( ' — ' );
		return {
			briefPatch: { summary },
			messages: [ { text: 'Added to the brief. Here’s the updated version.' } ],
			quickReplies: [],
			step: null,
			readyForReview: true,
		};
	}

	// First turn after picking a card.
	if ( ! state.step ) {
		const first = flow.steps[ 0 ];
		return {
			topic,
			briefPatch: { project: TOPICS[ topic ].label },
			messages: [ { text: `${ flow.intro } ${ first.ask }` } ],
			quickReplies: first.replies,
			step: first.key,
		};
	}

	const current = flow.steps.find( ( s ) => s.key === state.step ) || flow.steps[ 0 ];

	// A question instead of an answer: answer it, then repeat the current question.
	const faq = FAQ.find( ( f ) => f.match.test( text ) );
	if ( faq && isQuestion( text ) ) {
		return { messages: [ { text: faq.answer }, { text: current.ask } ], quickReplies: current.replies, step: current.key };
	}

	// Record the answer.
	const patch = {};
	if ( current.field === 'contact' ) {
		const email = ( text.match( EMAIL ) || [] )[ 0 ];
		if ( ! email ) {
			return { messages: [ { text: 'Could you include an email address so Scripts + Pixels can reply?' } ], quickReplies: [], step: current.key };
		}
		const name = text.replace( email, '' ).replace( /[,·|;:\-–]+/g, ' ' ).replace( /\b(my name is|i am|i'm|email|is|at)\b/gi, ' ' ).replace( /\s+/g, ' ' ).trim();
		patch.contact = { name, email };
	} else if ( current.field === 'summary' && /^skip$/i.test( text ) ) {
		patch.summary = '';
	} else {
		patch[ current.field ] = text;
		if ( current.field === 'platform' ) {
			patch.project = `${ TOPICS[ topic ].label } · ${ text }`;
		}
	}

	const next = stepAfter( flow, current.key );
	if ( ! next ) {
		return {
			briefPatch: patch,
			messages: [ { text: 'Thanks — that’s everything I need. Here’s the brief I’ll send Scripts + Pixels.' } ],
			quickReplies: [],
			step: null,
			readyForReview: true,
		};
	}

	const acks = [ 'Got it.', 'Perfect.', 'Noted.', 'Great.' ];
	return {
		briefPatch: patch,
		// Follow-ups that already read as a continuation ("And where…") need no acknowledgement (as in the designs).
		messages: [ { text: /^And /.test( next.ask ) ? next.ask : `${ acks[ state.messages.length % acks.length ] } ${ next.ask }` } ],
		quickReplies: next.replies,
		step: next.key,
	};
}

async function submitBrief( brief ) {
	await wait( 1100 );
	if ( submitFailuresLeft > 0 ) {
		submitFailuresLeft -= 1;
		throw new Error( 'Mock: submit failed' );
	}
	return {
		ref: `SP-${ 1000 + Math.floor( Math.random() * 9000 ) }`,
		emailCopyTo: brief.contact && brief.contact.email ? brief.contact.email : '',
	};
}

export const mockAdapter = {
	sendMessage,
	submitBrief,
	/** Steps per topic, exposed so the UI can show progress if wanted. */
	flows: FLOWS,
};
