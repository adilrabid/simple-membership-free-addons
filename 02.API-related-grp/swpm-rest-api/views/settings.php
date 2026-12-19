<?php
//Direct access to this file is not permitted
if ( ! defined( 'ABSPATH' ) ) {
	exit; //Exit if accessed directly
}
?>
<h3><?php esc_html_e( 'REST API Addon Settings', 'swpm-rest-api' ); ?></h3>
<p>
	<?php esc_html_e( 'This addon exposes your membership data over a REST API so external applications, automation tools and AI assistants can work with it.', 'swpm-rest-api' ); ?>
	<a href="https://simple-membership-plugin.com/" target="_blank"><?php esc_html_e( 'Read the usage documentation', 'swpm-rest-api' ); ?></a>
</p>

<table class="form-table">
	<tbody>
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable REST API', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="checkbox" name="swpm-rest-api-enable" value="1" <?php checked( $enable_api ); ?> />
				<p class="description">
					<?php esc_html_e( 'Turn the REST API on. While this is off, every endpoint of this addon returns a 403 response.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Allow write access', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="checkbox" name="swpm-rest-api-enable-write" value="1" <?php checked( $enable_write ); ?> />
				<p class="description">
					<?php esc_html_e( 'Allow API clients to create, update and delete data. Leave this off unless you need it. With it off the API is read-only for every API key, so a misconfigured or misbehaving application cannot modify or remove your members.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'API Keys', 'swpm-rest-api' ); ?></th>
			<td>
				<?php if ( '' !== $new_key ) { ?>
					<div class="notice notice-warning inline">
						<p><strong><?php esc_html_e( 'Your new API key. Copy it now, because it will not be shown again:', 'swpm-rest-api' ); ?></strong></p>
						<p><input type="text" size="70" value="<?php echo esc_attr( $new_key ); ?>" readonly="readonly" autocomplete="off" onfocus="this.select();" /></p>
					</div>
				<?php } ?>
				<?php if ( empty( $api_keys ) ) { ?>
					<p><?php esc_html_e( 'There are no API keys yet. Create one below.', 'swpm-rest-api' ); ?></p>
				<?php } else { ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Name', 'swpm-rest-api' ); ?></th>
								<th><?php esc_html_e( 'Key', 'swpm-rest-api' ); ?></th>
								<th><?php esc_html_e( 'Access', 'swpm-rest-api' ); ?></th>
								<th><?php esc_html_e( 'Created', 'swpm-rest-api' ); ?></th>
								<th><?php esc_html_e( 'Last Used', 'swpm-rest-api' ); ?></th>
								<th><?php esc_html_e( 'Revoke', 'swpm-rest-api' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $api_keys as $key_id => $key_details ) { ?>
								<tr>
									<td><?php echo esc_html( $key_details['name'] ); ?></td>
									<td><code>&hellip;<?php echo esc_html( $key_details['hint'] ); ?></code></td>
									<td>
										<?php
										if ( $key_details['can_write'] ) {
											esc_html_e( 'Read and write', 'swpm-rest-api' );
										} else {
											esc_html_e( 'Read only', 'swpm-rest-api' );
										}
										?>
										<?php if ( $key_details['can_write'] && ! $enable_write ) { ?>
											<br /><em><?php esc_html_e( 'Only reading for now, because write access is off above.', 'swpm-rest-api' ); ?></em>
										<?php } ?>
									</td>
									<td><?php echo esc_html( wp_date( get_option( 'date_format' ), $key_details['created'] ) ); ?></td>
									<td><?php echo isset( $last_used[ $key_id ] ) ? esc_html( wp_date( get_option( 'date_format' ), $last_used[ $key_id ] ) ) : esc_html__( 'Never', 'swpm-rest-api' ); ?></td>
									<td><input type="checkbox" name="swpm-rest-api-revoke-keys[]" value="<?php echo esc_attr( $key_id ); ?>" /></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					<p class="description">
						<?php esc_html_e( 'To cut off an application, tick Revoke and save. Its key stops working immediately and the other keys are not affected.', 'swpm-rest-api' ); ?>
					</p>
				<?php } ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Create an API Key', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="text" name="swpm-rest-api-new-key-name" value="" maxlength="60" autocomplete="off" placeholder="<?php esc_attr_e( 'Name, e.g. Claude', 'swpm-rest-api' ); ?>" />
				<select name="swpm-rest-api-new-key-access">
					<option value="read"><?php esc_html_e( 'Read only', 'swpm-rest-api' ); ?></option>
					<option value="write"><?php esc_html_e( 'Read and write', 'swpm-rest-api' ); ?></option>
				</select>
				<p class="description">
					<?php esc_html_e( 'Enter a name and save to create a key. Use a separate key for each application, so you can cut one off without affecting the others. Treat a key like a password: anyone holding it has the access you give it here.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Read Rate Limit', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-read" value="<?php echo esc_attr( $rate_limit_read ); ?>" />
				<p class="description">
					<?php esc_html_e( 'Read requests allowed per minute for each API client. Use 0 for no limit, or leave blank to restore the default.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Write Rate Limit', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-write" value="<?php echo esc_attr( $rate_limit_write ); ?>" />
				<p class="description">
					<?php esc_html_e( 'Create, update and delete requests allowed per minute for each API client. Use 0 for no limit, or leave blank to restore the default.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Failed API Key Limit', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="number" min="0" name="swpm-rest-api-rate-limit-failed-auth" value="<?php echo esc_attr( $rate_limit_failed_auth ); ?>" />
				<p class="description">
					<?php esc_html_e( 'Wrong API keys allowed per minute from one IP address before further API key requests from it are refused until the minute is up. Use 0 for no limit, or leave blank to restore the default.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'API Base URL', 'swpm-rest-api' ); ?></th>
			<td>
				<code><?php echo esc_html( $api_base_url ); ?></code>
				<p class="description">
					<?php
					printf(
						/* translators: %s: an example path to add to the API base address, such as /members. */
						esc_html__( 'The base address of the API. For example, append %s to it to list your member profiles.', 'swpm-rest-api' ),
						'<code>/members</code>'
					);
					?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'AI Connector Address (MCP)', 'swpm-rest-api' ); ?></th>
			<td>
				<input type="text" size="70" value="<?php echo esc_attr( $mcp_url ); ?>" readonly="readonly" onfocus="this.select();" />
				<p class="description">
					<?php esc_html_e( 'Lets AI assistants such as Claude work with your members, levels and transactions. The site must be reachable from the internet over HTTPS. The assistant can only change data if write access is allowed above and its API key has read and write access.', 'swpm-rest-api' ); ?>
				</p>
				<p class="description">
					<?php esc_html_e( 'To connect Claude: in Claude, open Plugins, choose Add, then Add custom connector, and paste this address into the Server URL field. Then select API key as the sign-in method, paste an API key created above and send it as Authorization: Bearer. If you change the write access setting later, remove the connector and add it again so Claude picks up the new list of tools.', 'swpm-rest-api' ); ?>
				</p>
			</td>
		</tr>
	</tbody>
</table>
