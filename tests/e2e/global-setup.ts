import { chromium, type FullConfig } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

import { ADMIN_STATE } from './utils';

/**
 * Logs in as the admin once and stores the session for admin specs.
 */
export default async function globalSetup( config: FullConfig ) {
	const { baseURL, channel } = config.projects[ 0 ].use;
	fs.mkdirSync( path.dirname( ADMIN_STATE ), { recursive: true } );

	const browser = await chromium.launch( { channel } );
	const page = await browser.newPage( { baseURL } );
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin/ );
	await page.context().storageState( { path: ADMIN_STATE } );
	await browser.close();
}
