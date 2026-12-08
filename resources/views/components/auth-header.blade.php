@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-1.5 text-center">
    <flux:heading size="xl" level="1" class="!text-[22px] !font-semibold">{{ $title }}</flux:heading>
    <flux:subheading class="text-[13px]">{{ $description }}</flux:subheading>
</div>
