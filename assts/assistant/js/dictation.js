/**
 * Mic dictation: speech-to-text + a live waveform while recording.
 *
 * Engine selection:
 *  - adapter.transcribe(blob) exists  → record audio (MediaRecorder) and send it there.
 *  - otherwise                        → browser dictation (Web Speech API), where supported.
 *  - neither available                → isSupported() is false and the mic button is hidden.
 *
 * Usage:
 *   const d = createDictation( { getAdapter, onLevel, onText, onState, onError } );
 *   d.start();  d.stop();  // resolves with the final transcript
 *   d.cancel();            // discards
 */

const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

export function createDictation( { getAdapter, onLevel, onText, onState, onError } ) {
	let mode = null; // 'speech' | 'server'
	let stream = null;
	let audioCtx = null;
	let raf = 0;
	let recognition = null;
	let recorder = null;
	let chunks = [];
	let finalText = '';
	let interim = '';
	let state = 'idle'; // idle | recording | transcribing
	let stopResolver = null;

	const setState = ( next ) => {
		state = next;
		onState && onState( next );
	};

	const useServer = () => typeof ( getAdapter().transcribe ) === 'function' && 'MediaRecorder' in window;

	function isSupported() {
		const hasMic = !! ( navigator.mediaDevices && navigator.mediaDevices.getUserMedia );
		return hasMic && ( useServer() || !! SpeechRecognition );
	}

	function startMeter() {
		try {
			const Ctx = window.AudioContext || window.webkitAudioContext;
			audioCtx = new Ctx();
			const source = audioCtx.createMediaStreamSource( stream );
			const analyser = audioCtx.createAnalyser();
			analyser.fftSize = 512;
			source.connect( analyser );
			const data = new Uint8Array( analyser.fftSize );
			const tick = () => {
				analyser.getByteTimeDomainData( data );
				let sum = 0;
				for ( let i = 0; i < data.length; i++ ) {
					const v = ( data[ i ] - 128 ) / 128;
					sum += v * v;
				}
				onLevel && onLevel( Math.min( 1, Math.sqrt( sum / data.length ) * 4 ) );
				raf = requestAnimationFrame( tick );
			};
			tick();
		} catch ( e ) {
			// Waveform is decorative; dictation still works without it.
		}
	}

	function cleanup() {
		cancelAnimationFrame( raf );
		raf = 0;
		if ( stream ) {
			stream.getTracks().forEach( ( t ) => t.stop() );
			stream = null;
		}
		if ( audioCtx ) {
			audioCtx.close().catch( () => {} );
			audioCtx = null;
		}
		recognition = null;
		recorder = null;
	}

	async function start() {
		if ( state !== 'idle' ) {
			return;
		}
		finalText = '';
		interim = '';
		chunks = [];
		try {
			stream = await navigator.mediaDevices.getUserMedia( { audio: true } );
		} catch ( e ) {
			onError && onError( e && e.name === 'NotAllowedError' ? 'permission' : 'unavailable' );
			return;
		}
		startMeter();
		mode = useServer() ? 'server' : 'speech';

		if ( mode === 'server' ) {
			recorder = new MediaRecorder( stream );
			recorder.ondataavailable = ( e ) => e.data && e.data.size && chunks.push( e.data );
			recorder.start();
		} else {
			recognition = new SpeechRecognition();
			recognition.lang = document.documentElement.lang || 'en-US';
			recognition.continuous = true;
			recognition.interimResults = true;
			recognition.onresult = ( event ) => {
				interim = '';
				for ( let i = event.resultIndex; i < event.results.length; i++ ) {
					const r = event.results[ i ];
					if ( r.isFinal ) {
						finalText += r[ 0 ].transcript;
					} else {
						interim += r[ 0 ].transcript;
					}
				}
				onText && onText( ( finalText + interim ).trim() );
			};
			recognition.onerror = ( event ) => {
				if ( event.error === 'not-allowed' || event.error === 'service-not-allowed' ) {
					onError && onError( 'permission' );
					cancel();
				} else if ( event.error !== 'no-speech' && event.error !== 'aborted' ) {
					onError && onError( 'unavailable' );
				}
			};
			recognition.onend = () => {
				if ( stopResolver ) {
					const text = ( finalText + interim ).trim();
					const resolve = stopResolver;
					stopResolver = null;
					cleanup();
					setState( 'idle' );
					resolve( text );
				} else if ( state === 'recording' && recognition ) {
					// Browsers end sessions after silence; keep listening until the user stops.
					try {
						recognition.start();
					} catch ( e ) {}
				}
			};
			try {
				recognition.start();
			} catch ( e ) {
				cleanup();
				onError && onError( 'unavailable' );
				return;
			}
		}
		setState( 'recording' );
	}

	/** Stop and return the transcript. */
	function stop() {
		if ( state !== 'recording' ) {
			return Promise.resolve( '' );
		}
		if ( mode === 'server' ) {
			setState( 'transcribing' );
			return new Promise( ( resolve ) => {
				recorder.onstop = async () => {
					const blob = new Blob( chunks, { type: recorder.mimeType || 'audio/webm' } );
					cleanup();
					try {
						const text = await getAdapter().transcribe( blob );
						setState( 'idle' );
						resolve( String( text || '' ).trim() );
					} catch ( e ) {
						setState( 'idle' );
						onError && onError( 'unavailable' );
						resolve( '' );
					}
				};
				recorder.stop();
			} );
		}
		return new Promise( ( resolve ) => {
			stopResolver = resolve;
			try {
				recognition.stop();
			} catch ( e ) {
				stopResolver = null;
				cleanup();
				setState( 'idle' );
				resolve( ( finalText + interim ).trim() );
			}
		} );
	}

	/** Stop and discard. */
	function cancel() {
		stopResolver = null;
		if ( recognition ) {
			recognition.onend = null;
			try {
				recognition.abort();
			} catch ( e ) {}
		}
		if ( recorder && recorder.state !== 'inactive' ) {
			recorder.onstop = null;
			try {
				recorder.stop();
			} catch ( e ) {}
		}
		cleanup();
		if ( state !== 'idle' ) {
			setState( 'idle' );
		}
	}

	return { isSupported, start, stop, cancel, getState: () => state };
}
