<?php
//Direct access to this file is not permitted
if ( ! defined( 'ABSPATH' ) ) {
	exit; //Exit if accessed directly
}
?>
<h3><?php echo SwpmUtils::_( 'REST API Addon Settings' ); ?></h3>
<p>
	<?php echo SwpmUtils::_( 'This addon exposes your membership data over a REST API so external applications, automation tools and AI assistants can work with it.' ); ?>
	<a href="https://simple-membership-plugin.com/" target="_blank"><?php echo SwpmUtils::_( 'Read the usage documentation' ); ?></a>
</p>

<table class="form-table">
	<tbody>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Enable REST API' ); ?></th>
			<td>
				<input type="checkbox" name="swpm-rest-api-enable" value="1" <?php checked( $enable_api ); ?> />
				<p class="description">
					<?php echo SwpmUtils::_( 'Turn the REST API on. While this is off, every endpoint of this addon returns a 403 response.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Allow write access' ); ?></th>
			<td>
				<input type="checkbox" name="swpm-rest-api-enable-write" value="1" <?php checked( $enable_write ); ?> />
				<p class="description">
					<?php echo SwpmUtils::_( 'Allow API clients to create, update and delete data. Leave this off unless you need it. With it off the API is read-only for every API key, so a misconfigured or misbehaving application cannot modify or remove your members.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'API Keys' ); ?></th>
			<td>
				<?php if ( '' !== $new_key ) { ?>
					<div class="notice notice-warning inline">
						<p><strong><?php echo SwpmUtils::_( 'Your new API key. Copy it now, because it will not be shown again:' ); ?></strong></p>
						<p><input type="text" size="70" value="<?php echo esc_attr( $new_key ); ?>" readonly="readonly" autocomplete="off" onfocus="this.select();" /></p>
					</div>
				<?php } ?>
				<?php if ( empty( $api_keys ) ) { ?>
					<p><?php echo SwpmUtils::_( 'There are no API keys yet. Create one below.' ); ?></p>
				<?php } else { ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php echo SwpmUtils::_( 'Name' ); ?></th>
								<th><?php echo SwpmUtils::_( 'Key' ); ?></th>
								<th><?php echo SwpmUtils::_( 'Access' ); ?></th>
								<th><?php echo SwpmUtils::_( 'Created' ); ?></th>
								<th><?php echo SwpmUtils::_( 'Last Used' ); ?></th>
								<th><?php echo SwpmUtils::_( 'Revoke' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $api_keys as $key_id => $key_details ) { ?>
								<tr>
									<td><?php echo esc_html( $key_details['name'] ); ?></td>
									<td><code>&hellip;<?php echo esc_html( $key_details['hint'] ); ?></code></td>
									<td>
										<?php echo $key_details['can_write'] ? SwpmUtils::_( 'Read and write' ) : SwpmUtils::_( 'Read only' ); ?>
										<?php if ( $key_details['can_write'] && ! $enable_write ) { ?>
											<br /><em><?php echo SwpmUtils::_( 'Only reading for now, because write access is off above.' ); ?></em>
										<?php } ?>
									</td>
									<td><?php echo esc_html( wp_date( get_option( 'date_format' ), $key_details['created'] ) ); ?></td>
									<td><?php echo isset( $last_used[ $key_id ] ) ? esc_html( wp_date( get_option( 'date_format' ), $last_used[ $key_id ] ) ) : SwpmUtils::_( 'Never' ); ?></td>
									<td><input type="checkbox" name="swpm-rest-api-revoke-keys[]" value="<?php echo esc_attr( $key_id ); ?>" /></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					<p class="description">
						<?php echo SwpmUtils::_( 'To cut off an application, tick Revoke and save. Its key stops working immediately and the other keys are not affected.' ); ?>
					</p>
				<?php } ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Create an API Key' ); ?></th>
			<td>
				<input type="text" name="swpm-rest-api-new-key-name" value="" maxlength="60" autocomplete="off" placeholder="<?php echo esc_attr( SwpmUtils::_( 'Name, e.g. Claude' ) ); ?>" />
				<select name="swpm-rest-api-new-key-access">
					<option value="read"><?php echo SwpmUtils::_( 'Read only' ); ?></option>
					<option value="write"><?php echo SwpmUtils::_( 'Read and write' ); ?></option>
				</select>
				<p class="description">
					<?php echo SwpmUtils::_( 'Enter a name and save to create a key. Use a separate key for each application, so you can cut one off without affecting the others. Treat a key like a password: anyone holding it has the access you give it here.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Read Rate Limit' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-read" value="<?php echo esc_attr( $rate_limit_read ); ?>" />
				<p class="description">
					<?php echo SwpmUtils::_( 'Read requests allowed per minute for each API client. Use 0 for no limit, or leave blank to restore the default.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Write Rate Limit' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-write" value="<?php echo esc_attr( $rate_limit_write ); ?>" />
				<p class="description">
					<?php echo SwpmUtils::_( 'Create, update and delete requests allowed per minute for each API client. Use 0 for no limit, or leave blank to restore the default.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'Failed API Key Limit' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-failed-auth" value="<?php echo esc_attr( $rate_limit_failed_auth ); ?>" />
				<p class="description">
					<?php echo SwpmUtils::_( 'Wrong API keys allowed per minute from one IP address before further API key requests from it are refused until the minute is up. Use 0 for no limit, or leave blank to restore the default.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'API Base URL' ); ?></th>
			<td>
				<code><?php echo esc_html( $api_base_url ); ?></code>
				<p class="description">
					<?php echo SwpmUtils::_( 'The base address of the API. For example, append <code>/members</code> to it to list your member profiles.' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php echo SwpmUtils::_( 'AI Connector Address (MCP)' ); ?></th>
			<td>
				<input type="text" size="70" value="<?php echo esc_attr( $mcp_url ); ?>" readonly="readonly" onfocus="this.select();" />
				<p class="description">
					<?php echo SwpmUtils::_( 'Lets AI assistants such as Claude work with your members, levels and transactions. The site must be reachable from the internet over HTTPS. The assistant can only change data if write access is allowed above and its API key has read and write access.' ); ?>
				</p>
				<p class="description">
					<?php echo SwpmUtils::_( 'To connect Claude: in Claude, open Plugins, choose Add, then Add custom connector, and paste this address into the Server URL field. Then select API key as the sign-in method, paste an API key created above and send it as Authorization: Bearer. If you change the write access setting later, remove the connector and add it again so Claude picks up the new list of tools.' ); ?>
				</p>
			</td>
		</tr>
	</tbody>
</table>
