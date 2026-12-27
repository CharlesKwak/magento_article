<?php
declare(strict_types=1);

// Each post has a stable ID matching docs/screenshots/media/cover-{id}.webp.
// The two translations share the publication date, category, tags and view count.
return [
    'categories' => [
        'en' => ['home' => 'At home', 'objects' => 'Objects', 'studio' => 'Studio'],
        'ko' => ['home' => '집에서', 'objects' => '사물', 'studio' => '작업실'],
    ],
    'tags' => [
        'en' => ['clay' => 'Ceramics', 'wood' => 'Wood', 'light' => 'Lighting', 'linen' => 'Linen'],
        'ko' => ['clay' => '도자기', 'wood' => '나무', 'light' => '조명', 'linen' => '리넨'],
    ],
    'posts' => [
        1 => [
            'date' => '2026-05-18', 'category' => 'home', 'labels' => ['clay', 'linen'], 'views' => 354,
            'en' => [
                'Mina Park', 'The quiet art of setting the table',
                'A stack of warm white plates, a length of linen and enough room to pass the bread. Our Sunday table starts with three simple decisions.',
                ['Start with the plates', 'We set out the largest plates first. When their rims almost touch, we move the serving bowls to one end and leave a little room between places for elbows.'],
                ['Leave a fold in the cloth', 'A soft crease down the middle of the linen gives us a line to follow. The water jug goes at one end, a little dish of salt at the other.'],
            ],
            'ko' => [
                '박미나', '차분한 일요일의 식탁을 차리는 법',
                '포근한 흰빛을 띤 접시와 리넨 한 장, 빵을 건넬 만큼의 여유. 일요일 식탁을 차릴 때 가장 먼저 정하는 세 가지입니다.',
                ['접시부터 놓기', '큰 접시를 먼저 놓습니다. 접시 가장자리가 맞닿을 만큼 좁다면 큰 그릇은 식탁 한쪽으로 옮겨 팔꿈치를 놓을 자리를 만듭니다.'],
                ['천에 남은 주름 따라가기', '리넨 가운데 옅게 남은 주름이 기준선이 됩니다. 한쪽 끝에 물병을, 반대쪽 끝에 작은 소금 그릇을 놓습니다.'],
            ],
        ],
        2 => [
            'date' => '2026-05-06', 'category' => 'objects', 'labels' => ['wood'], 'views' => 821,
            'en' => [
                'Finn Ellis', 'A chair for the reading corner',
                'On the curve of an oak backrest and the small distance between a favourite chair and the window.',
                ['Follow the grain', 'The grain of the oak runs around the back of the chair in a single arc. A thumb finds the same rounded edge each time we pull it closer to the light.'],
                ['Try a different angle', 'Turning the chair slightly away from the window lets the afternoon sun fall across an open book. A low stool beside it is just big enough for a mug.'],
            ],
            'ko' => [
                '핀 엘리스', '책 읽는 자리를 위한 의자',
                '참나무 등받이의 곡선과 좋아하는 의자를 창가에서 얼마나 띄워 둘지에 관한 이야기입니다.',
                ['나뭇결을 따라', '참나무의 결이 등받이를 따라 한 번에 휘어집니다. 햇빛 쪽으로 의자를 당길 때마다 엄지손가락이 둥근 모서리에 닿습니다.'],
                ['각도 바꾸기', '창문을 등지고 살짝 비스듬히 앉으면 오후 햇살이 펼친 책 위에 닿습니다. 곁에 둔 낮은 스툴은 머그잔 하나를 올리기에 알맞습니다.'],
            ],
        ],
        3 => [
            'date' => '2026-04-24', 'category' => 'studio', 'labels' => ['light', 'wood'], 'views' => 496,
            'en' => [
                'June Han', 'Pools of light',
                'At dusk we take an opal glass lamp from shelf to shelf in the studio, watching what happens to the shadows.',
                ['A lamp at eye level', 'On the top shelf, the glass becomes a second moon in the dark window. The worktable below stays in shadow.'],
                ['Closer to the work', 'On the oak desk the lamp draws a pale circle around a pencil and a folded sketch. This is where we leave it for the evening.'],
            ],
            'ko' => [
                '한준', '빛이 고이는 자리',
                '해 질 무렵 작업실에서 유백색 유리 조명을 이 선반에서 저 선반으로 옮기며 그림자가 어떻게 바뀌는지 살폈습니다.',
                ['눈높이에 둔 조명', '맨 위 선반에 올리니 유리갓이 어두운 창에 또 하나의 달처럼 비칩니다. 아래 작업대에는 그늘이 남습니다.'],
                ['손 가까운 곳으로', '참나무 책상 위로 옮기자 연필과 접힌 스케치 주변에 옅은 빛의 원이 생깁니다. 오늘 저녁은 이 자리가 좋겠습니다.'],
            ],
        ],
        4 => [
            'date' => '2026-04-12', 'category' => 'studio', 'labels' => ['clay'], 'views' => 702,
            'en' => [
                'Mina Park', 'The hand behind the bowl',
                'A morning at the wheel with a potter who shapes each rim to fit the way we hold a bowl of soup.',
                ['Opening the clay', 'Two thumbs press into the centre of the spinning clay. The opening grows slowly until it is wide enough to hold a cupped palm.'],
                ['Finishing the rim', 'A wet strip of leather smooths the lip. On the underside a shallow groove gives cold fingers somewhere to rest around a warm bowl.'],
            ],
            'ko' => [
                '박미나', '그릇을 빚는 손',
                '국그릇을 감싸 쥐는 손에 맞춰 가장자리를 다듬는 도예가와 물레 앞에서 아침을 보냈습니다.',
                ['흙의 가운데를 열기', '회전하는 흙의 중심을 두 엄지로 누릅니다. 손바닥을 오므려 넣을 수 있을 때까지 천천히 넓힙니다.'],
                ['가장자리 다듬기', '젖은 가죽 조각으로 그릇의 입술을 매끄럽게 만듭니다. 바닥에 얕게 파 둔 홈에는 따뜻한 그릇을 감싼 손가락이 머뭅니다.'],
            ],
        ],
        5 => [
            'date' => '2026-03-21', 'category' => 'home', 'labels' => ['linen'], 'views' => 251,
            'en' => [
                'June Han', 'Living with linen',
                'What six months of washing, folding and sleeping on a pair of flax sheets taught us about texture.',
                ['The first week', 'The new sheets held a sharp crease after folding. In the morning light, each fine slub in the weave cast its own small shadow.'],
                ['Six months later', 'The cloth now settles in soft folds at the foot of the bed. We still find the thicker threads by touch when we turn down the covers.'],
            ],
            'ko' => [
                '한준', '리넨과 사는 계절',
                '여섯 달 동안 아마포 시트를 빨고 개고 그 위에서 잠들며 알게 된 천의 촉감을 기록했습니다.',
                ['첫 일주일', '새 시트를 접으면 날카로운 주름이 남았습니다. 아침빛이 비칠 때면 실이 도톰하게 뭉친 자리마다 작은 그림자가 졌습니다.'],
                ['여섯 달 뒤', '이제 천은 침대 발치에서 부드럽게 접힙니다. 잠자리를 펼칠 때마다 굵은 실이 지나간 자리는 여전히 손끝에 느껴집니다.'],
            ],
        ],
        6 => [
            'date' => '2026-03-05', 'category' => 'objects', 'labels' => ['clay', 'light'], 'views' => 188,
            'en' => [
                'Finn Ellis', 'A place for stems',
                'One branch, a narrow ceramic neck and the long afternoon shadow that completes the arrangement.',
                ['Choose a branch', 'A crooked stem from the garden leans to the left. We turn the vase until the branch follows the slope of its shoulder.'],
                ['Watch the wall', 'Late in the day a second branch appears on the plaster. Moving the vase a hand’s width from the wall gives that shadow room to grow.'],
            ],
            'ko' => [
                '핀 엘리스', '가지 하나를 위한 자리',
                '가지 하나와 목이 좁은 도자기 화병, 길게 늘어지는 오후의 그림자가 작은 풍경을 완성합니다.',
                ['가지 고르기', '정원에서 가져온 구부러진 가지가 왼쪽으로 기웁니다. 가지가 화병의 어깨선을 따라갈 때까지 화병을 돌립니다.'],
                ['벽 바라보기', '해가 기울면 벽에 또 하나의 가지가 나타납니다. 화병을 벽에서 한 뼘 떼어 놓으면 그림자가 자랄 자리가 생깁니다.'],
            ],
        ],
    ],
];
