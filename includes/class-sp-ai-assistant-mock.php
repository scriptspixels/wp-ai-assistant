<?php
/**
 * Scripted assistant for local development without an API key (provider "mock").
 *
 * Generic scripted flows with no network calls, so the full experience works end to end through
 * the REST API on a fresh install.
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
	 * Contact question, naming who follows up.
	 *
	 * @return array Step.
	 */
	private static function contact_step() {
		return array( 'contact', 'Who should ' . SP_AI_Assistant_Config::contact_name() . ' reply to? Your name and email work best.', array() );
	}

	/**
	 * Conversation scripts for the default topics. Each step is [ key/field, question, quick replies ].
	 * Topics without a script here use general_flow().
	 *
	 * @return array
	 */
	private static function flows() {
		return array(
			'sales'   => array(
				'intro' => 'Glad you’re interested.',
				'steps' => array(
					array( 'direction', 'What are you looking for?', array( 'Product info', 'Pricing', 'A demo or call', 'Something else' ) ),
					array( 'timeline', 'When are you hoping to get started?', array( 'ASAP', 'This month', 'In a few months', 'Just exploring' ) ),
					array( 'budget', 'Do you have a rough budget in mind? A ballpark is fine.', array( 'Not sure yet' ) ),
					array( 'company', 'What’s the name of your company or organisation?', array( 'Just me' ) ),
					self::contact_step(),
					array( 'summary', 'Last one — anything else that would help?', array( 'Skip' ) ),
				),
			),
			'support' => array(
				'intro' => 'Let’s get this sorted.',
				'steps' => array(
					array( 'platform', 'Which product, service, or order is this about?', array() ),
					array( 'direction', 'Is something not working, a how-to question, or a request?', array( 'Not working', 'How-to question', 'Account or billing', 'Feature request' ) ),
					self::contact_step(),
					array( 'summary', 'Briefly, what’s happening? Steps to reproduce help a lot.', array( 'Skip' ) ),
				),
			),
		);
	}

	/**
	 * Script for the general topic and for any topic the site owner added.
	 *
	 * @return array
	 */
	private static function general_flow() {
		return array(
			'intro' => 'Happy to help.',
			'steps' => array(
				array( 'direction', 'What would you like help with?', array() ),
				self::contact_step(),
				array( 'summary', 'Anything else ' . SP_AI_Assistant_Config::contact_name() . ' should know?', array( 'Skip' ) ),
			),
		);
	}

	/**
	 * Questions the mock can answer at any point: [ pattern, answer ]. Answers hand off to the
	 * follow-up name rather than stating facts the site owner hasn't given.
	 *
	 * @return array
	 */
	private static function faq() {
		$name = SP_AI_Assistant_Config::contact_name();
		return array(
			array( '/\b(price|pricing|cost|rate|how much|quote)\b/iu', 'Pricing depends on what you need, so I can’t quote here — ' . $name . ' will follow up with details once you send your inquiry.' ),
			array( '/\b(how long|turnaround|reply|respond|hear back)\b/iu', $name . ' replies to every inquiry by email as soon as they can.' ),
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
		$name   = SP_AI_Assistant_Config::contact_name();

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
					'messages'     => array( 'Before I put that together, what name and email should ' . $name . ' reply to?' ),
					'quickReplies' => array(),
					'step'         => 'contact',
				);
			}
			return array(
				'messages'       => array( 'Here’s what I’ll send ' . $name . '. Confirm it on the review screen.' ),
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
				'messages'       => array( 'Added to your inquiry. Here’s the updated version.' ),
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
					'messages'     => array( 'Could you include an email address so ' . $name . ' can reply?' ),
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
				'messages'       => array( 'Thanks — that’s everything I need. Here’s what I’ll send ' . $name . '.' ),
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
	 * Guess a default topic from free text. The caller ignores keys the site owner removed.
	 *
	 * @param string $text Visitor message.
	 * @return string|null
	 */
	private static function detect_topic( $text ) {
		$t = mb_strtolower( $text );
		if ( preg_match( '/\b(help|support|problem|issue|bug|broken|error|not working|refund|account|login|order)\b/u', $t ) ) {
			return 'support';
		}
		if ( preg_match( '/\b(buy|purchase|price|pricing|cost|quote|demo|plan|hire|project|interested)\b/u', $t ) ) {
			return 'sales';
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
