/**
 * Shared definitions: topics (welcome cards) and brief fields (review table).
 */

const ICONS = {
	development: 'topic-dev.svg',
	automation: 'topic-ai.svg',
	analytics: 'topic-analytics.svg',
	plugin: 'topic-plugin.svg',
};

const DEFAULT_TOPICS = [
	{ key: 'development', label: 'Development project' },
	{ key: 'automation', label: 'AI + automation' },
	{ key: 'analytics', label: 'Analytics + MarTech' },
	{ key: 'plugin', label: 'Plugin support' },
];

/** Topics from the plugin's Settings ([ { key, label } ]), printed with the module data. */
function configTopics() {
	const el = document.getElementById( 'wp-script-module-data-sp-assistant' );
	try {
		const topics = el ? JSON.parse( el.textContent ).topics : null;
		return Array.isArray( topics ) && topics.length ? topics : DEFAULT_TOPICS;
	} catch ( e ) {
		return DEFAULT_TOPICS;
	}
}

export const TOPICS = Object.fromEntries(
	configTopics().map( ( t ) => [ String( t.key ), { label: String( t.label ), icon: ICONS[ t.key ] || 'sparkle-msg.svg' } ] )
);

export const TOPIC_KEYS = Object.keys( TOPICS );

/** Review table rows, in order. Labels can vary by topic. */
export const BRIEF_FIELDS = [
	{ key: 'project', label: 'Project' },
	{ key: 'platform', label: 'Platform', labels: { automation: 'Current tools', analytics: 'Current setup', plugin: 'Plugin' } },
	{ key: 'direction', label: 'Direction', labels: { automation: 'Goal', analytics: 'Goal', plugin: 'Request type' } },
	{ key: 'integrations', label: 'Integrations', labels: { automation: 'AI provider', analytics: 'Platforms', plugin: 'Environment' } },
	{ key: 'timeline', label: 'Timeline' },
	{ key: 'budget', label: 'Budget' },
	{ key: 'company', label: 'Company' },
	{ key: 'contact', label: 'Contact' },
];

export function emptyBrief() {
	return { project: '', platform: '', direction: '', integrations: '', timeline: '', budget: '', company: '', contact: null, summary: '' };
}

export function formatBriefValue( key, value ) {
	if ( key === 'contact' ) {
		if ( ! value ) {
			return '';
		}
		return [ value.name, value.email ].filter( Boolean ).join( ' · ' );
	}
	return value || '';
}
