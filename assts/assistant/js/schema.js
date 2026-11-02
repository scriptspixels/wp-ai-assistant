/**
 * Shared definitions: topics (welcome cards) and brief fields (review table).
 */

export const TOPICS = {
	development: { label: 'Development project', icon: 'topic-dev.svg' },
	automation: { label: 'AI + automation', icon: 'topic-ai.svg' },
	analytics: { label: 'Analytics + MarTech', icon: 'topic-analytics.svg' },
	plugin: { label: 'Plugin support', icon: 'topic-plugin.svg' },
};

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
