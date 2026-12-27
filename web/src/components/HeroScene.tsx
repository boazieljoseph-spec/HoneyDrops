import type { CSSProperties, ReactNode } from 'react';
import { Parallax } from '../parallax';

const STARS = Array.from({ length: 46 }, (_, index) => {
  const x = (index * 197.3 + 61) % 1440;
  const y = ((index * 89.7 + 23) % 470) + 20;
  const radius = 0.7 + ((index * 7) % 10) / 9;
  const delay = ((index * 13) % 50) / 10;
  const opacity = 0.35 + ((index * 11) % 6) / 10;

  return { x, y, radius, delay, opacity };
});

function SceneLayer({
  speed,
  depth,
  className,
  children,
}: {
  speed: number;
  depth: number;
  className?: string;
  children: ReactNode;
}) {
  return (
    <Parallax speed={speed} max={180} className={`scene-layer ${className ?? ''}`}>
      <div className="scene-mouse" style={{ '--depth-px': `${depth}px` } as CSSProperties}>
        {children}
      </div>
    </Parallax>
  );
}

/**
 * Layered sunrise scene. Each layer moves at its own scroll speed and also
 * follows the pointer (see --mx / --my on .hero).
 */
export function HeroScene() {
  return (
    <div className="hero-scene" aria-hidden="true">
      <div className="hero-scene__base" />

      <SceneLayer speed={0.03} depth={-5} className="scene-layer--stars">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice">
          {STARS.map((star, index) => (
            <circle
              key={index}
              cx={star.x}
              cy={star.y}
              r={star.radius}
              fill="#f8dfa5"
              opacity={star.opacity}
              className="scene-star"
              style={{ animationDelay: `${star.delay}s` }}
            />
          ))}
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.07} depth={10} className="scene-layer--birds">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice">
          <g className="scene-birds" fill="none" stroke="#07140f" strokeWidth="2.4" strokeLinecap="round" opacity="0.8">
            <path d="M1010 350 q9 -9 18 0 q9 -9 18 0" />
            <path d="M1074 318 q7 -7 14 0 q7 -7 14 0" />
            <path d="M1130 366 q6 -6 12 0 q6 -6 12 0" />
            <path d="M962 306 q5 -5 10 0 q5 -5 10 0" />
          </g>
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.1} depth={16} className="scene-layer--glow">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
          <defs>
            <radialGradient id="sunGlow" cx="50%" cy="50%" r="50%">
              <stop offset="0%" stopColor="#ffd98a" stopOpacity="0.85" />
              <stop offset="35%" stopColor="#f3ae4a" stopOpacity="0.45" />
              <stop offset="70%" stopColor="#c87a2a" stopOpacity="0.16" />
              <stop offset="100%" stopColor="#c87a2a" stopOpacity="0" />
            </radialGradient>
            <radialGradient id="horizonWarm" cx="50%" cy="100%" r="70%">
              <stop offset="0%" stopColor="#f6b654" stopOpacity="0.55" />
              <stop offset="60%" stopColor="#d58a2f" stopOpacity="0.18" />
              <stop offset="100%" stopColor="#d58a2f" stopOpacity="0" />
            </radialGradient>
          </defs>
          <ellipse cx="770" cy="590" rx="520" ry="380" fill="url(#sunGlow)" className="scene-sun-glow" />
          <ellipse cx="720" cy="720" rx="760" ry="240" fill="url(#horizonWarm)" />
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.14} depth={24} className="scene-layer--hills">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
          <defs>
            <linearGradient id="hillFar" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#16382c" />
              <stop offset="100%" stopColor="#0d271f" />
            </linearGradient>
          </defs>
          <path
            d="M0 652 C120 630 220 642 330 648 C470 656 560 620 700 630 C850 640 940 618 1080 628 C1200 636 1330 610 1440 624 L1440 700 L0 700 Z"
            fill="url(#hillFar)"
          />
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.18} depth={30} className="scene-layer--sun">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
          <defs>
            <linearGradient id="sunDisc" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#ffe6a8" />
              <stop offset="55%" stopColor="#f4b957" />
              <stop offset="100%" stopColor="#e59a3a" />
            </linearGradient>
          </defs>
          <ellipse cx="770" cy="658" rx="168" ry="34" fill="url(#sunDisc)" opacity="0.96" />
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.22} depth={36} className="scene-layer--lake">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
          <defs>
            <linearGradient id="lakeWater" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#3a3a22" />
              <stop offset="28%" stopColor="#1d2c20" />
              <stop offset="100%" stopColor="#0a1813" />
            </linearGradient>
            <linearGradient id="lakeReflect" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#f7c263" stopOpacity="0.55" />
              <stop offset="100%" stopColor="#f7c263" stopOpacity="0" />
            </linearGradient>
          </defs>
          <rect x="0" y="672" width="1440" height="228" fill="url(#lakeWater)" />
          <ellipse cx="770" cy="676" rx="220" ry="16" fill="url(#lakeReflect)" />
          <g stroke="#f7c263" strokeLinecap="round" opacity="0.4">
            <line x1="690" y1="690" x2="850" y2="690" strokeWidth="2" />
            <line x1="720" y1="702" x2="820" y2="702" strokeWidth="1.6" opacity="0.7" />
            <line x1="670" y1="716" x2="870" y2="716" strokeWidth="1.4" opacity="0.5" />
            <line x1="735" y1="732" x2="805" y2="732" strokeWidth="1.4" opacity="0.45" />
            <line x1="700" y1="752" x2="840" y2="752" strokeWidth="1.2" opacity="0.3" />
          </g>
        </svg>
      </SceneLayer>

      <SceneLayer speed={0.3} depth={44} className="scene-layer--land">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
          <defs>
            <linearGradient id="landNear" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#0c2019" />
              <stop offset="100%" stopColor="#05100c" />
            </linearGradient>
          </defs>
          {/* Left bank */}
          <path d="M0 650 C90 640 190 660 280 690 C330 708 360 740 385 790 C400 830 410 870 415 900 L0 900 Z" fill="url(#landNear)" />
          {/* Right bank with small rise */}
          <path
            d="M1440 690 C1360 676 1270 690 1190 716 C1120 740 1080 780 1055 830 C1042 860 1035 880 1032 900 L1440 900 Z"
            fill="url(#landNear)"
          />
          {/* Distant tree line on the left bank */}
          <g fill="#06130e">
            <path d="M196 668 l10 -34 l10 34 z" />
            <path d="M226 676 l12 -42 l12 42 z" />
            <path d="M262 690 l11 -36 l11 36 z" />
            <path d="M118 656 l8 -26 l8 26 z" />
          </g>
          {/* Hut silhouette on the right */}
          <g fill="#05110d">
            <path d="M1238 706 L1278 668 L1318 706 Z" />
            <rect x="1250" y="704" width="56" height="34" />
          </g>
          {/* Acacia trees on the right bank */}
          <g fill="#05110d">
            <path d="M1150 738 l5 -46 l4 46 z" />
            <path d="M1118 698 C1128 684 1170 680 1186 692 C1168 696 1138 700 1118 698 Z" />
            <path d="M1112 708 C1130 698 1172 696 1192 706 C1170 710 1136 712 1112 708 Z" />
            <path d="M1330 722 l6 -58 l5 58 z" />
            <path d="M1288 674 C1304 654 1360 650 1382 666 C1356 672 1316 678 1288 674 Z" />
            <path d="M1280 688 C1304 674 1366 672 1394 686 C1362 692 1312 694 1280 688 Z" />
            <path d="M1078 764 l4 -32 l4 32 z" />
            <path d="M1056 738 C1064 728 1094 726 1106 734 C1090 738 1070 740 1056 738 Z" />
          </g>
          <g fill="none" stroke="#07150f" strokeWidth="2" opacity="0.7">
            <path d="M470 700 q6 -6 12 0 q6 -6 12 0" />
            <path d="M520 690 q5 -5 10 0 q5 -5 10 0" />
          </g>
        </svg>
      </SceneLayer>

      <div className="hero-scene__vignette" />
    </div>
  );
}
