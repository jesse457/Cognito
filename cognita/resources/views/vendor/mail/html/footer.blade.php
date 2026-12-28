<tr>
<td class="footer" align="center">
<p class="footer-copy">{{ trim((string) $slot) !== '' ? trim((string) $slot) : '© '.date('Y').' '.config('app.name', 'Cognita').'. All rights reserved.' }}</p>
<p class="footer-note">Automated message · {{ config('app.name', 'Cognita') }} live classroom workspace</p>
</td>
</tr>
