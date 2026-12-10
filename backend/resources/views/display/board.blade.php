<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $branch->name }} | Live Queue Board</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #0b1329;
            color: #ffffff;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            min-height: 100vh;
            overflow-x: hidden;
        }

        .header-bar {
            background: #111e42;
            border-bottom: 2px solid #1e293b;
            padding: 1rem 2rem;
        }

        .serving-card {
            background: linear-gradient(145deg, #0f244a, #163163);
            border: 2px solid #0284c7;
            border-radius: 1.5rem;
            box-shadow: 0 0 35px rgba(2, 132, 199, 0.35);
        }

        .token-giant {
            font-size: 7rem;
            font-weight: 900;
            letter-spacing: 2px;
            color: #38bdf8;
            text-shadow: 0 0 25px rgba(56, 189, 248, 0.4);
            line-height: 1;
        }

        .counter-badge {
            background: #22c55e;
            color: #064e3b;
            font-size: 2.2rem;
            font-weight: 800;
            border-radius: 0.75rem;
            padding: 0.5rem 2rem;
            display: inline-block;
        }

        .waiting-item {
            background: #162447;
            border-radius: 0.75rem;
            border: 1px solid rgba(255, 255, 255, 0.08);
            padding: 1rem 1.5rem;
            margin-bottom: 0.75rem;
        }

        .token-mini {
            font-size: 2rem;
            font-weight: 800;
            color: #fbbf24;
        }
    </style>
</head>

<body class="d-flex flex-column justify-content-between">
    <!-- Header -->
    <div class="header-bar d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <i class="fa-solid fa-hospital fa-2x text-primary"></i>
            <div>
                <h3 class="fw-bold mb-0 text-white">{{ $branch->name }}</h3>
                <span class="text-white-50 small">Public Live Queue Information System</span>
            </div>
        </div>
        <div class="text-end">
            <h4 class="fw-bold mb-0 text-primary" id="liveClock">--:--:--</h4>
            <div class="text-white-50 small">{{ \Carbon\Carbon::now($branch->timezone)->format('l, F d, Y') }}</div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="container-fluid px-4 py-4 flex-grow-1">
        <div class="row g-4 align-items-stretch">
            <!-- Left: Currently Serving Token -->
            <div class="col-lg-7">
                <div class="serving-card p-5 text-center h-100 d-flex flex-column justify-content-center">
                    <span class="text-uppercase fw-bold text-white-50 mb-2"
                        style="letter-spacing: 3px; font-size: 1.25rem;">
                        <i class="fa-solid fa-bell text-warning me-2"></i>Now Serving
                    </span>

                    <div id="servingTokenNumber" class="token-giant my-3">
                        @if ($snapshot['serving']->isNotEmpty())
                            {{ $snapshot['serving']->first()->token_number }}
                        @else
                            ----
                        @endif
                    </div>

                    <div>
                        <div id="servingCounterBadge" class="counter-badge mb-3">
                            @if ($snapshot['serving']->isNotEmpty())
                                {{ $snapshot['serving']->first()->counter_number }}
                            @else
                                Please Wait
                            @endif
                        </div>
                    </div>

                    <div id="servingServiceName" class="fs-4 fw-semibold text-white-50">
                        @if ($snapshot['serving']->isNotEmpty())
                            {{ $snapshot['serving']->first()->service->name }}
                        @else
                            Waiting for next call...
                        @endif
                    </div>
                </div>
            </div>

            <!-- Right: Next Waiting Queue -->
            <div class="col-lg-5">
                <div class="h-100 p-4 rounded-4" style="background: #111e42; border: 1px solid #1e293b;">
                    <div
                        class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                        <h4 class="fw-bold text-white mb-0">
                            <i class="fa-solid fa-list-ol text-warning me-2"></i>Next Up
                        </h4>
                        <span id="waitingCountBadge"
                            class="badge bg-warning text-dark fs-6">{{ $snapshot['waiting_count'] }} Waiting</span>
                    </div>

                    <div id="waitingListContainer">
                        @forelse($snapshot['waiting']->take(6) as $waitToken)
                            <div class="waiting-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="token-mini">{{ $waitToken->token_number }}</div>
                                    <div class="small text-white-50">{{ $waitToken->service->name }}</div>
                                </div>
                                <div class="text-end">
                                    <span
                                        class="badge bg-primary text-uppercase">{{ $waitToken->priority === 1 ? 'Booked' : 'Walk-In' }}</span>
                                    <div class="small text-white-50 mt-1">Wait:
                                        {{ $waitToken->created_at->diffInMinutes(now()) }}m</div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-5 text-white-50">
                                <i class="fa-solid fa-check-double fa-3x mb-3 text-secondary"></i>
                                <h5>Queue is currently clear</h5>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Ticker / Footer -->
    <div class="p-3 text-center text-white-50 border-top border-secondary" style="background: #090e1f;">
        <i class="fa-solid fa-circle-info text-primary me-2"></i>
        <span>Please proceed to your assigned counter/room immediately when your token is chimed and displayed.</span>
    </div>

    <!-- Scripts -->
    <script>
        // Digital Clock
        function updateClock() {
            const now = new Date();
            document.getElementById('liveClock').textContent = now.toLocaleTimeString();
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Audio Chime Synthesizer via Web Audio API (Zero external audio file dependency)
        let audioCtx = null;

        function playChime() {
            try {
                if (!audioCtx) {
                    audioCtx = new(window.AudioContext || window.webkitAudioContext)();
                }
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(659.25, audioCtx.currentTime); // E5
                osc.frequency.exponentialRampToValueAtTime(880, audioCtx.currentTime + 0.3); // A5
                gain.gain.setValueAtTime(0.3, audioCtx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.8);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start();
                osc.stop(audioCtx.currentTime + 0.8);
            } catch (e) {}
        }

        let lastServingToken =
            "{{ $snapshot['serving']->isNotEmpty() ? $snapshot['serving']->first()->token_number : '' }}";

        // Polling Real-Time Queue Feed every 3 seconds
        setInterval(function() {
            fetch("{{ route('display.data', $branch->id) }}")
                .then(res => res.json())
                .then(data => {
                    // Update Serving
                    const servingEl = document.getElementById('servingTokenNumber');
                    const counterEl = document.getElementById('servingCounterBadge');
                    const serviceEl = document.getElementById('servingServiceName');

                    if (data.serving && data.serving.length > 0) {
                        const top = data.serving[0];
                        if (top.token_number !== lastServingToken) {
                            lastServingToken = top.token_number;
                            playChime();
                        }
                        servingEl.textContent = top.token_number;
                        counterEl.textContent = top.counter_number || 'Proceed';
                        serviceEl.textContent = top.service ? top.service.name : '';
                    } else {
                        servingEl.textContent = '----';
                        counterEl.textContent = 'Please Wait';
                        serviceEl.textContent = 'Waiting for next call...';
                    }

                    // Update Waiting
                    document.getElementById('waitingCountBadge').textContent = `${data.waiting_count} Waiting`;
                    const container = document.getElementById('waitingListContainer');
                    if (!data.waiting || data.waiting.length === 0) {
                        container.innerHTML =
                            `<div class="text-center py-5 text-white-50"><i class="fa-solid fa-check-double fa-3x mb-3 text-secondary"></i><h5>Queue is currently clear</h5></div>`;
                    } else {
                        let html = '';
                        data.waiting.slice(0, 6).forEach(token => {
                            html += `
                                <div class="waiting-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="token-mini">${token.token_number}</div>
                                        <div class="small text-white-50">${token.service ? token.service.name : ''}</div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-primary text-uppercase">${token.priority === 1 ? 'Booked' : 'Walk-In'}</span>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;
                    }
                })
                .catch(err => console.error(err));
        }, 3000);
    </script>
</body>

</html>
