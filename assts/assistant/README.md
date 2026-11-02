# S+P Assistant (frontend)

Conversational contact experience on the home page. Frontend only: every answer today comes
from a mock. The UI is fully separated from the response logic, so the LLM/API can be plugged in
later without touching the interface.

Loaded by `inc/assistant.php` (home page only). Plain ES modules, no build step.

## Files

| File | Role |
| --- | --- |
| `js/adapter.js` | **Integration point.** `sendMessage()` / `submitBrief()` / optional `transcribe()`. Points at the mock today. |
| `js/mock.js` | Mocked conversation: topic flows, FAQ answers, brief collection, demo switches. |
| `js/schema.js` | Topics and brief fields (labels shown in the review card). |
| `js/store.js` | Conversation state, owned by the frontend, persisted in `sessionStorage` (survives refresh, cleared when the tab closes). |
| `js/conversation.js` | Controller: every user action goes through here, calls the adapter, updates state. |
| `js/dictation.js` | Mic: browser speech-to-text (Web Speech API) + live waveform, or `adapter.transcribe()` if provided. |
| `js/ui.js` | Rendering only: overlay, views, composer, quick replies, focus trap, keyboard, screen-reader announcements. |
| `js/main.js` | Boot, "Start a conversation" / "Send a message" buttons, `window.SPAssistant`. |
| `assistant.css` | Styles (desktop + mobile, from the Figma file). |

## Connecting the real AI

Implement the same two functions and swap the adapter, either by editing `adapter.js`
(`let adapter = mockAdapter;`) or at runtime from any script:

```js
window.SPAssistant.setAdapter( {
	async sendMessage( message, state ) {
		const res = await fetch( '/wp-json/sp/v1/assistant', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { message, state } ),
		} );
		if ( ! res.ok ) throw new window.SPAssistant.AssistantUnavailableError();
		return res.json();
	},
	async submitBrief( brief, state ) {
		// … send the brief, return { ref, emailCopyTo }
	},
	// async transcribe( audioBlob ) { return 'text'; }   // optional server-side speech-to-text
} );
```

### `sendMessage( message, conversationState )`

`message` is what the visitor typed, dictated or tapped. `conversationState` is a read-only copy
of the state (topic, step, messages, brief…). Return:

```js
{
	messages: [ { text: 'Assistant reply' } ],   // one or more bubbles, in order
	quickReplies: [ 'Option A', 'Option B' ],    // optional chips
	briefPatch: { timeline: 'Within a month' },  // optional, merged into the brief
	step: 'budget',                              // optional, the question now being asked
	topic: 'development',                        // optional: development | automation | analytics | plugin
	readyForReview: true,                        // optional, shows "Here's what I'll send"
}
```

Throw / reject → "Assistant unavailable" state; the visitor's message is kept and "Try again" re-sends it.

### `submitBrief( brief, conversationState )`

Called on "Confirm & send". Return `{ ref, emailCopyTo }` → "Brief sent" state.
Throw / reject → "Brief couldn't be sent" state with retry.

### Brief fields

`project, platform, direction, integrations, timeline, budget, company, contact { name, email }, summary`
(labels in `schema.js`).

## Demo switches (mock only)

Add to the home page URL to preview states:

- `?assistant=unavailable` — every message fails (Assistant unavailable)
- `?assistant=submit-error` — sending the brief fails (error state)
- `?assistant=fast` — no artificial "thinking" delay

## JavaScript API

```js
SPAssistant.open();      SPAssistant.close();      SPAssistant.reset();
SPAssistant.getState();  SPAssistant.setAdapter( adapter );
```

Any element with `data-sp-assistant-open` opens the overlay; `data-sp-form-toggle` shows the
traditional contact form.
