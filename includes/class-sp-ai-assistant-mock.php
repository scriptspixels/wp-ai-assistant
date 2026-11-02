<?php
/**
 * Scripted assistant for local development without an API key (provider "mock").
 *
 * Server-side port of the theme's assets/assistant/js/mock.js: same flows, questions and quick
 * replies, so the full experience works end to end through the REST API.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mock provider.
 */
class SP_AI_Assistant_Mock {

	const EMAIL = '/[^\s@]+@[^\s@]+\.[^\s@]{2,}/u';

	/**
	 * Steps shared by the project topics.
	 *
	 * @return array
	 */
	private static function common_tail() {
		return array(
			array( 'timeline', 'When would you ideally like this live?', array( 'ASAP', '1–3 months', '3–6 months', 'Flexible' ) ),
			array( 'budget', 'Do you have a rough budget range in mind? A ballpark is fine.', array( 'Under $10k', '$10k–$25k', '$25k–$50k', '$50k+', 'Not sure yet' ) ),
			array( 'company', 'What’s the name of your company or organisation?', array( 'Agency', 'In-house team', 'Freelancer', 'Just me' ) ),
			array( 'contact', 'Who should Scripts + Pixels reply to? Your name and email work best.', array() ),
			array( 'summary', 'Last one — in a sentence or two, what would make this project a success for you?', array( 'Skip' ) ),
		);
	}

	/**
	 * Conversation scripts per topic. Each step is [ key/field, question, quick replies ].
	 *
	 * @return array
	 */
	private static function flows() {
		return array(
			'development' => array(
				'intro' => 'A build, good place to start.',
				'steps' => array_merge(
					array(
						array( 'platform', 'What platform or stack are you working with today?', array( 'WordPress', 'Shopify', 'Custom / other', 'Starting from scratch' ) ),
						array( 'direction', 'And where do you want to take it, keep the current platform, go headless, or a full rebuild?', array( 'Keep current platform', 'Full rebuild', 'Still deciding' ) ),
						array( 'integrations', 'Any integrations it needs to talk to — CRM, payments, analytics, an API?', array( 'CRM', 'Payments', 'Analytics', 'None yet' ) ),
					),
					self::common_tail()
				),
			),
			'automation'  => array(
				'intro' => 'AI and automation, love it.',
				'steps' => array_merge(
					array(
						array( 'platform', 'Where does the work happen today — which tools or systems are involved?', array( 'WordPress', 'Google Workspace', 'HubSpot / CRM', 'Custom app' ) ),
						array( 'direction', 'What would you like AI to take off your plate?', array( 'Content workflows', 'Lead intake', 'Customer support', 'Internal ops' ) ),
						array( 'integrations', 'Do you already use an AI provider or should we recommend one?', array( 'OpenAI', 'Anthropic', 'Recommend one', 'Not sure' ) ),
					),
					self::common_tail()
				),
			),
			'analytics'   => array(
				'intro' => 'Measurement done right makes everything else easier.',
				'steps' => array_merge(
					array(
						array( 'platform', 'Which analytics and tag setup do you have today?', array( 'GA4 + GTM', 'GA4 only', 'Other tools', 'Nothing yet' ) ),
						array( 'direction', 'What’s the main goal — fix tracking, add conversions, or a full audit?', array( 'Fix tracking', 'Conversion tracking', 'Full audit' ) ),
						array( 'integrations', 'Any ad or marketing platforms that need data too?', array( 'Google Ads', 'Meta', 'LinkedIn', 'None yet' ) ),
					),
					self::common_tail()
				),
			),
			'plugin'      => array(
				'intro' => 'Happy to help with that.',
				'steps' => array(
					array( 'platform', 'Which plugin is this about?', array( 'Direct Answer', 'Easy DataLayer Manager', 'MotionPlayer for Rive', 'Something else' ) ),
					array( 'direction', 'Is it a bug, a setup question, or a feature request?', array( 'Bug', 'Setup question', 'Feature request', 'Licensing' ) ),
					array( 'integrations', 'Which WordPress and PHP versions are you on, roughly?', array( 'Latest versions', 'Not sure' ) ),
					array( 'company', 'What’s the site or company name?', array() ),
					array( 'contact', 'Who should Scripts + Pixels reply to? Your name and email work best.', array() ),
					array( 'summary', 'Briefly, what’s happening? Steps to reproduce help a lot.', array( 'Skip' ) ),
				),
			),
		);
	}

	/**
	 * Script for a topic the site owner added, which has no flow of its own.
	 *
	 * @return array
	 */
	private static function general_flow() {
		$name = SP_AI_Assistant_Config::contact_name();
		return array(
			'intro' => 'Happy to help.',
			'steps' => array(
				array( 'direction', 'What would you like help with?', array() ),
				array( 'contact', 'Who should ' . $name . ' reply to? Your name and email work best.', array() ),
				array( 'summary', 'Anything else ' . $name . ' should know?', array( 'Skip' ) ),
			),
		);
	}

	/**
	 * Questions about Scripts + Pixels the mock can answer at any point: [ pattern, answer ].
	 *
	 * @return array
	 */
	private static function faq() {
		return array(
			array( '/\b(price|pricing|cost|rate|how much|quote)\b/iu', 'Every project is scoped individually, so I can’t quote here — but a clear brief gets you an accurate estimate from Scripts + Pixels quickly.' ),
			array( '/\b(who|danny|team|studio|about)\b/iu', 'Scripts + Pixels is an independent software studio in Los Angeles. It builds WordPress plugins, AI workflows, and analytics, with architecture-level thinking.' ),
			array( '/\b(how long|timeline|turnaround|reply|respond)\b/iu', 'Scripts + Pixels replies to new briefs within 1–2 business days, usually sooner. Project timelines depend on scope.' ),
			array( '/\b(service|services|offer|do you do|can you)\b/iu', 'Development projects, AI + automation, analytics + MarTech, and support for the S+P plugins.' ),
			array( '/\b(plugin|plugins)\b/iu', 'The studio makes Direct Answer, Easy DataLayer Manager and MotionPlayer for Rive.' ),
		);
	}

	/**
	 * Reply to one visitor message.
	 *
	 * @param string $text  Visitor message (sanitized).
	 * @param array  $state Sanitized state: topic, step, brief, messages.
	 * @return array Adapter response: messages, quickReplies, briefPatch, step, topic, readyForReview.
	 */
	public static function reply( $text, array $state ) {
		$topics = SP_AI_Assistant_Briefs::topics();
		$flows  = self::flows();

		// Topic chosen from the welcome cards (the UI sends the card label).
		$card_topic = array_search( mb_strtolower( $text ), array_map( 'mb_strtolower', $topics ), true );
		$topic      = $state['topic'] ? $state['topic'] : ( false !== $card_topic ? $card_topic : null );
		$faq        = self::faq_answer( $text );

		// No topic yet: try to infer it, or answer and offer the topics.
		if ( ! $topic ) {
			$topic = self::detect_topic( $text );
			$topic = $topic && isset( $topics[ $topic ] ) ? $topic : null;
			if ( ! $topic ) {
				return array(
					'messages'     => array( $faq ? $faq : 'Happy to help. Which of these is closest to what you need?' ),
					'quickReplies' => array_values( $topics ),
					'step'         => null,
				);
			}
			$flow  = $flows[ $topic ] ?? self::general_flow();
			$first = $flow['steps'][0];
			return array(
				'topic'        => $topic,
				'briefPatch'   => array( 'project' => $topics[ $topic ] ),
				'messages'     => array_merge( $faq ? array( $faq ) : array(), array( $flow['intro'] . ' ' . $first[1] ) ),
				'quickReplies' => $first[2],
				'step'         => $first[0],
			);
		}

		$flow  = $flows[ $topic ] ?? self::general_flow();
		$brief = $state['brief'];

		// Stopping ends the chat on the review screen. That is the only way to send a brief or an inquiry.
		if ( self::is_stopping( $text ) ) {
			if ( '' === $brief['contact']['email'] ) {
				return array(
					'messages'     => array( 'Before I put that together, what name and email should Scripts + Pixels reply to?' ),
					'quickReplies' => array(),
					'step'         => 'contact',
				);
			}
			return array(
				'messages'       => array( 'Here’s what I’ll send Scripts + Pixels. Confirm it on the review screen.' ),
				'quickReplies'   => array(),
				'step'           => null,
				'readyForReview' => true,
			);
		}

		// After "Continue the conversation": treat the message as an addition or correction.
		if ( ! $state['step'] && '' !== $brief['contact']['email'] ) {
			if ( $faq && self::is_question( $text ) ) {
				return array(
					'messages'       => array( $faq ),
					'quickReplies'   => array(),
					'step'           => null,
					'readyForReview' => true,
				);
			}
			return array(
				'briefPatch'     => array( 'summary' => implode( ' — ', array_filter( array( $brief['summary'], $text ) ) ) ),
				'messages'       => array( 'Added to the brief. Here’s the updated version.' ),
				'quickReplies'   => array(),
				'step'           => null,
				'readyForReview' => true,
			);
		}

		// First turn after picking a card.
		if ( ! $state['step'] ) {
			$first = $flow['steps'][0];
			return array(
				'topic'        => $topic,
				'briefPatch'   => array( 'project' => $topics[ $topic ] ),
				'messages'     => array( $flow['intro'] . ' ' . $first[1] ),
				'quickReplies' => $first[2],
				'step'         => $first[0],
			);
		}

		$index   = array_search( $state['step'], array_column( $flow['steps'], 0 ), true );
		$index   = false === $index ? 0 : $index;
		$current = $flow['steps'][ $index ];

		// A question instead of an answer: answer it, then repeat the current question.
		if ( $faq && self::is_question( $text ) ) {
			return array(
				'messages'     => array( $faq, $current[1] ),
				'quickReplies' => $current[2],
				'step'         => $current[0],
			);
		}

		// Record the answer.
		$patch = array();
		$field = $current[0];
		if ( 'contact' === $field ) {
			if ( ! preg_match( self::EMAIL, $text, $match ) ) {
				return array(
					'messages'     => array( 'Could you include an email address so Scripts + Pixels can reply?' ),
					'quickReplies' => array(),
					'step'         => $field,
				);
			}
			$name             = str_replace( $match[0], '', $text );
			$name             = preg_replace( '/[,·|;:\-–]+/u', ' ', $name );
			$name             = preg_replace( '/\b(my name is|i am|i\'m|email|is|at)\b/iu', ' ', $name );
			$patch['contact'] = array(
				'name'  => trim( preg_replace( '/\s+/u', ' ', $name ) ),
				'email' => $match[0],
			);
		} elseif ( 'summary' === $field && preg_match( '/^skip$/i', $text ) ) {
			$patch['summary'] = '';
		} else {
			$patch[ $field ] = $text;
			if ( 'platform' === $field ) {
				$patch['project'] = $topics[ $topic ] . ' · ' . $text;
			}
		}

		$next = $flow['steps'][ $index + 1 ] ?? null;
		if ( ! $next ) {
			return array(
				'briefPatch'     => $patch,
				'messages'       => array( 'Thanks — that’s everything I need. Here’s the brief I’ll send Scripts + Pixels.' ),
				'quickReplies'   => array(),
				'step'           => null,
				'readyForReview' => true,
			);
		}

		// Follow-ups that already read as a continuation ("And where…") need no acknowledgement.
		$acks = array( 'Got it.', 'Perfect.', 'Noted.', 'Great.' );
		$ack  = $acks[ count( $state['messages'] ) % count( $acks ) ];
		return array(
			'briefPatch'   => $patch,
			'messages'     => array( 0 === strpos( $next[1], 'And ' ) ? $next[1] : $ack . ' ' . $next[1] ),
			'quickReplies' => $next[2],
			'step'         => $next[0],
		);
	}

	/**
	 * Whether the visitor is ending the chat rather than answering another question.
	 *
	 * @param string $text Visitor message.
	 * @return bool
	 */
	private static function is_stopping( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( '' === $text ) {
			return false;
		}
		return 1 === preg_match(
			'/\b(send( it| the (message|brief|email))?|submit( it| the (message|brief))?|that.?s (it|all|enough)|i.?m done|all set|nothing else|no changes|forget it|never ?mind|stop chatting|done chatting)\b/u',
			$text
		);
	}

	/**
	 * Canned answer for a question about the studio, if one matches.
	 *
	 * @param string $text Visitor message.
	 * @return string
	 */
	private static function faq_answer( $text ) {
		foreach ( self::faq() as $faq ) {
			if ( preg_match( $faq[0], $text ) ) {
				return $faq[1];
			}
		}
		return '';
	}

	/**
	 * Guess the topic from free text.
	 *
	 * @param string $text Visitor message.
	 * @return string|null
	 */
	private static function detect_topic( $text ) {
		$t = mb_strtolower( $text );
		if ( preg_match( '/plugin|direct answer|datalayer|motionplayer|rive|bug|licen/u', $t ) ) {
			return 'plugin';
		}
		if ( preg_match( '/\bai\b|automat|llm|chatbot|gpt|agent/u', $t ) ) {
			return 'automation';
		}
		if ( preg_match( '/analytic|ga4|gtm|tracking|tag|martech|conversion/u', $t ) ) {
			return 'analytics';
		}
		if ( preg_match( '/site|website|build|develop|wordpress|shopify|app|redesign|rebuild/u', $t ) ) {
			return 'development';
		}
		return null;
	}

	/**
	 * Whether the message reads as a question.
	 *
	 * @param string $text Visitor message.
	 * @return bool
	 */
	private static function is_question( $text ) {
		return (bool) preg_match( '/\?\s*$/u', $text ) || (bool) preg_match( '/^(who|what|how|why|when|where|do|does|can|is|are)\b/iu', trim( $text ) );
	}
}
