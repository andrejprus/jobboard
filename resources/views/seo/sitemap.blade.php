<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($entries as $entry)
    <url><loc>{{ $entry['url'] }}</loc>@if ($entry['lastmod'] !== null)<lastmod>{{ $entry['lastmod'] }}</lastmod>@endif</url>
@endforeach
</urlset>
