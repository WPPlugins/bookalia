<?php
/**
 * The grey placeholder a website part shows while its script loads.
 *
 * Every website part (booking form, account, calendars, lists) starts as an empty box that the
 * website script fills in. Before, that box only held a short "Loading..." line, so the page
 * jumped when the real part appeared. Now the box keeps the space of the real part:
 *
 * - The `.bkf-loading` line becomes empty space of the right size with a small Bookalia b in the
 *   middle, in the site's main colour, with no background of its own (light and dark sites).
 *   Its text stays for screen readers only.
 * - Each part has a sensible starting height, larger on phones.
 * - After the part has loaded once, the browser keeps its real height (per page, part, phone
 *   or laptop width, and signed in or not) in localStorage, and the next visit reserves exactly
 *   that much space before anything else draws. Only a number is kept, nothing about the person.
 *
 * The styles and the small script are printed inline with the first part on the page, because
 * the website stylesheet is only added once a part is found, which is too late to stop the jump.
 * WordPress prints them (handles with inline CSS and JS, see Bookalia\Core\InlineAssets).
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Placeholder styles and the remembered height script.
 */
final class Skeleton {

	/**
	 * Whether the styles and script are already on this page.
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Starting heights in pixels per part (laptop, phone), before the real height is known.
	 */
	public const HEIGHTS = array(
		'form'       => array( 620, 760 ),
		'portal'     => array( 520, 620 ),
		'login'      => array( 460, 500 ),
		'register'   => array( 520, 580 ),
		'reset'      => array( 360, 400 ),
		'confirmed'  => array( 440, 520 ),
		'reschedule' => array( 560, 700 ),
		'cancel'     => array( 400, 460 ),
	);

	/**
	 * Starting heights of every part, with the parts of add-ons.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	private static function heights(): array {
		/**
		 * Filter the starting heights in pixels per website part.
		 *
		 * @param array<string, array{0: int, 1: int}> $heights Part => laptop, phone.
		 */
		return (array) apply_filters( 'bookalia_skeleton_heights', self::HEIGHTS );
	}

	/**
	 * Wrap a website part box: styles and script once per page before it, the height call after it.
	 *
	 * @param string $html The `<div class="bkf" data-bookalia="...">` box.
	 * @return string
	 */
	public static function wrap( string $html ): string {
		$before = '';
		if ( ! self::$printed ) {
			self::$printed = true;
			// The site's own colours come with it, so the b has the right colour from the first frame.
			$before = \Bookalia\Core\InlineAssets::style( 'bookalia-skeleton', self::css() . SiteLook::css() )
				. \Bookalia\Core\InlineAssets::script( 'bookalia-skeleton', self::script() );
		}
		return $before . $html;
	}

	/**
	 * The Bookalia b, split in two masks: the stem and bowl, and the time block that pulses.
	 *
	 * @return array{0: string, 1: string} Data URLs.
	 */
	public static function marks(): array {
		$head = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="20 8 86 104">';
		$b    = $head . '<rect x="20" y="8" width="23" height="104" rx="11.5"/><path d="M94.32 78.99A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="#000" stroke-width="23"/></svg>';
		$blk  = $head . '<path d="M72.99 51.68A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="#000" stroke-width="23"/></svg>';
		return array(
			'url("data:image/svg+xml,' . rawurlencode( $b ) . '")',
			'url("data:image/svg+xml,' . rawurlencode( $blk ) . '")',
		);
	}

	/**
	 * Placeholder styles: no background (it sits on any light or dark page), only the space of
	 * the real part and a small Bookalia b in the middle, in the site's main colour.
	 *
	 * @return string
	 */
	public static function css(): string {
		$laptop = '';
		$phone  = '';
		foreach ( self::heights() as $view => $h ) {
			$laptop .= '[data-bookalia="' . $view . '"]{--bkf-skel-h:' . (int) $h[0] . 'px}';
			$phone  .= '[data-bookalia="' . $view . '"]{--bkf-skel-h:' . (int) $h[1] . 'px}';
		}
		list( $b, $blk ) = self::marks();
		// The same colour order as the website parts: the owner's look, else the theme's main colour.
		$colour = 'var(--bkf-ac,var(--wp--preset--color--primary,var(--e-global-color-primary,var(--wp--preset--color--accent,currentColor))))';
		$mark   = 'content:"";position:absolute;top:50%;left:50%;width:40px;height:48px;margin:-24px 0 0 -20px;background:' . $colour . ';'
			. '-webkit-mask:var(--m) center/contain no-repeat;mask:var(--m) center/contain no-repeat;';
		return '.bkf-loading{display:block;position:relative;box-sizing:border-box;width:100%;min-height:var(--bkf-skel-h,360px);'
			. 'margin:0;padding:0;background:transparent;font-size:0;line-height:0;color:inherit}'
			. '.bkf-loading::before{' . $mark . '--m:' . $b . ';animation:bkf-b 1.6s ease-in-out infinite}'
			. '.bkf-loading::after{' . $mark . '--m:' . $blk . ';animation:bkf-blk 1.6s ease-in-out infinite}'
			. '@keyframes bkf-b{0%,100%{opacity:.85}50%{opacity:1}}'
			. '@keyframes bkf-blk{0%,100%{opacity:.25;transform:scale(.92)}50%{opacity:1;transform:scale(1)}}'
			. '@media (prefers-reduced-motion:reduce){.bkf-loading::before,.bkf-loading::after{animation:none;opacity:1;transform:none}}'
			. $laptop
			. '@media (max-width:700px){' . $phone . '}';
	}

	/**
	 * The script: put back the remembered height now, and remember the real height once loaded.
	 *
	 * @return string
	 */
	public static function script(): string {
		// No "<" and no "&" in this code: it is printed with the first part inside the page
		// content, and block themes run the text formatter over that HTML, which would change them.
		return '(function(){window.bookaliaSkel=function(el){try{'
			. 'if(!el||!el.getAttribute||!el.hasAttribute("data-bookalia"))return;'
			. 'var b=document.body,li=b?b.classList.contains("logged-in"):false,'
			. 'k="bkf-h:"+el.getAttribute("data-bookalia")+":"+location.pathname+":"+(700>=window.innerWidth?"s":"l")+":"+(li?1:0),'
			. 'h=parseInt(localStorage.getItem(k),10);'
			. 'if(h>80){if(5000>h){el.style.setProperty("--bkf-skel-h",h+"px");}}'
			. 'if(!window.ResizeObserver)return;var t,o=new ResizeObserver(function(){clearTimeout(t);'
			. 't=setTimeout(function(){if(el.querySelector(".bkf-loading"))return;'
			. 'var n=Math.round(el.getBoundingClientRect().height);if(n>80){if(5000>n){localStorage.setItem(k,String(n));}}o.disconnect();},900);});'
			. 'o.observe(el);}catch(e){}};'
			// Each website part box as the page is read: the saved height is set before it shows.
			. 'var scan=function(){var l=document.querySelectorAll(".bkf[data-bookalia]");for(var i=0;l.length>i;i++){if(!l[i].bkfSkel){l[i].bkfSkel=1;window.bookaliaSkel(l[i]);}}};'
			. 'scan();if(window.MutationObserver){if("loading"===document.readyState){var m=new MutationObserver(scan);m.observe(document.documentElement,{childList:true,subtree:true});'
			. 'document.addEventListener("DOMContentLoaded",function(){scan();m.disconnect();});}}'
			. 'document.addEventListener("DOMContentLoaded",scan);'
			. '})();';
	}
}
