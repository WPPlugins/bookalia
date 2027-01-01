/** @jsxRuntime classic */
/** @jsx createElement */
/**
 * Lia, Bookalia's mascot, in the admin. The art lives in lia-art.js (also written to
 * bookalia/assets/lia). Her small moves (wave, blink, sleepy Zs) stop for people who
 * ask for less motion, and when Settings, Look turns smooth motion off. RTL mirrors her.
 */
import { createElement, useMemo } from '@wordpress/element';
import { liaSvg } from './lia-art';

export default function Lia( { pose = 'wave', size = 120, label = '', className = '' } ) {
	// The markup is our own static art, never user text (the label is stripped of < > & ").
	const html = useMemo( () => liaSvg( pose, { size, title: label } ), [ pose, size, label ] );
	return <span className={ 'lia lia-' + pose + ( className ? ' ' + className : '' ) } style={ { width: size } } dangerouslySetInnerHTML={ { __html: html } } />;
}
