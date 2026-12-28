@props(['url'])
<tr>
<td class="header" align="left">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="brand-table">
<tr>
<td class="brand-mark" width="42" height="42" align="center" valign="middle">
<a href="{{ $url }}" class="brand-mark-link">C</a>
</td>
<td class="brand-copy" style="padding-left: 12px; text-align: left;">
<a href="{{ $url }}" class="brand-link">
<span class="brand-name">{{ trim((string) $slot) !== '' ? trim((string) $slot) : config('app.name', 'Cognita') }}</span>
<span class="brand-tagline">Live classroom workspace</span>
</a>
</td>
</tr>
</table>
</td>
</tr>
