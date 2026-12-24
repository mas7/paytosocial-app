# LinkedIn Video Upload Support (Phase 2.2)

**Status**: Researched, Ready to Implement
**Priority**: Medium (after Phase 2.1 image support is tested)
**Date**: 2025-12-31

---

## Overview

LinkedIn supports video uploads via the Videos API, which follows a similar pattern to image uploads. Videos uploaded can be reused across different post formats (feed posts, sponsored ads, etc.).

---

## API Documentation

- **Videos API**: [LinkedIn Videos API Documentation](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api?view=li-lms-2025-11)
- **Posts API**: [LinkedIn Posts API Documentation](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api?view=li-lms-2025-11)

---

## Video Upload Process

### Step 1: Initialize Video Upload

**Endpoint**: `https://api.linkedin.com/rest/videos?action=initializeUpload`

**Request**:

```typescript
{
  initializeUploadRequest: {
    owner: `urn:li:person:${accountId}`,
    fileSizeBytes: videoBuffer.length,
    uploadCaptions: false,
    uploadThumbnail: false,
  }
}
```

**Response**:

```typescript
{
  value: {
    uploadInstructions: [
      {
        uploadUrl: "https://...", // URL to upload video
        firstByte: 0,
        lastByte: 1234567,
      }
    ],
    video: "urn:li:video:{id}", // Video URN to use in post
  }
}
```

### Step 2: Upload Video Binary

**Method**: PUT to uploadUrl from Step 1

**Headers**:

- `Authorization: Bearer {access_token}`
- `Content-Type: application/octet-stream`

**Body**: Video file buffer

### Step 3: Create Post with Video

**Endpoint**: `https://api.linkedin.com/rest/posts`

**Post Body**:

```typescript
{
  author: `urn:li:person:${accountId}`,
  commentary: "Post caption here",
  visibility: "PUBLIC",
  content: {
    media: {
      id: "urn:li:video:{id}", // Video URN from Step 1
      altText: "Video description",
    }
  },
  distribution: {
    feedDistribution: "MAIN_FEED",
    targetEntities: [],
    thirdPartyDistributionChannels: [],
  },
  lifecycleState: "PUBLISHED",
  isReshareDisabledByAuthor: false,
}
```

---

## Implementation Code (Draft)

```typescript
/**
 * Upload video to LinkedIn and get video URN
 */
async function uploadVideoToLinkedIn(
  videoUrl: string,
  accessToken: string,
  accountId: string
): Promise<string> {
  try {
    console.log(`[LinkedIn] Uploading video from: ${videoUrl}`);

    // Step 1: Download video from URL
    const videoResponse = await fetch(videoUrl);
    if (!videoResponse.ok) {
      throw new Error(`Failed to download video: ${videoResponse.status}`);
    }

    const videoBuffer = Buffer.from(await videoResponse.arrayBuffer());
    console.log(`[LinkedIn] Downloaded video, size: ${videoBuffer.length} bytes`);

    // Step 2: Initialize video upload
    const initResponse = await fetch(
      'https://api.linkedin.com/rest/videos?action=initializeUpload',
      {
        method: 'POST',
        headers: {
          Authorization: `Bearer ${accessToken}`,
          'Content-Type': 'application/json',
          'LinkedIn-Version': '202411',
          'X-Restli-Protocol-Version': '2.0.0',
        },
        body: JSON.stringify({
          initializeUploadRequest: {
            owner: `urn:li:person:${accountId}`,
            fileSizeBytes: videoBuffer.length,
            uploadCaptions: false,
            uploadThumbnail: false,
          },
        }),
      }
    );

    if (!initResponse.ok) {
      const errorData = await initResponse.json().catch(() => ({}));
      throw new Error(`Failed to initialize video upload: ${initResponse.statusText}`);
    }

    const initData = await initResponse.json();
    const uploadUrl = initData.value?.uploadInstructions?.[0]?.uploadUrl;
    const videoUrn = initData.value?.video;

    if (!uploadUrl || !videoUrn) {
      throw new Error('No upload URL or video URN returned');
    }

    console.log(`[LinkedIn] Got upload URL and video URN: ${videoUrn}`);

    // Step 3: Upload video binary to LinkedIn
    const uploadResponse = await fetch(uploadUrl, {
      method: 'PUT',
      headers: {
        Authorization: `Bearer ${accessToken}`,
        'Content-Type': 'application/octet-stream',
      },
      body: videoBuffer,
    });

    if (!uploadResponse.ok) {
      throw new Error(`Failed to upload video binary: ${uploadResponse.statusText}`);
    }

    console.log(`[LinkedIn] ✅ Video uploaded successfully: ${videoUrn}`);

    // Note: Video may need processing time before it can be posted
    // Consider adding a delay or polling mechanism

    return videoUrn;
  } catch (error: any) {
    console.error('[LinkedIn] Video upload failed:', error);
    Sentry.captureException(error, {
      tags: { service: 'linkedin_api', component: 'video_upload' },
      extra: { videoUrl },
    });
    throw error;
  }
}
```

---

## Key Features

### Video Reusability

- Videos uploaded can be reused across different formats
- Same video can be used in feed posts, sponsored ads, etc.
- No need to upload the same video multiple times

### Captions & Thumbnails

- Can upload captions independently (`.srt`, `.vtt` files)
- Can upload custom thumbnails
- Multipart upload for large files

### Supported Formats

- **Video**: MP4, MOV, AVI, FLV, MPEG, WMV
- **Max Duration**: 10 minutes
- **Max File Size**: 5 GB
- **Recommended**: H.264 codec, AAC audio

---

## Implementation Considerations

### 1. File Size & Upload Time

Videos are much larger than images:

- **Image**: ~100KB - 5MB (fast upload)
- **Video**: ~10MB - 500MB+ (slow upload)

**Solution**: Add progress tracking and timeout handling

```typescript
const uploadResponse = await fetch(uploadUrl, {
  method: 'PUT',
  body: videoBuffer,
  signal: AbortSignal.timeout(300000), // 5 minute timeout
});
```

### 2. Video Processing Time

LinkedIn needs time to process videos after upload:

- Transcoding to different resolutions
- Generating thumbnails
- Creating preview clips

**Solution**: Add polling or webhook for processing status

```typescript
// Poll video status after upload
async function waitForVideoProcessing(videoUrn: string, accessToken: string) {
  const maxAttempts = 30; // 30 attempts
  const delayMs = 2000; // 2 seconds between attempts

  for (let i = 0; i < maxAttempts; i++) {
    const status = await checkVideoStatus(videoUrn, accessToken);
    if (status === 'READY') {
      return true;
    }
    await new Promise((resolve) => setTimeout(resolve, delayMs));
  }

  throw new Error('Video processing timeout');
}
```

### 3. User Experience

Video uploads take longer:

- Show upload progress bar
- Display "Processing video..." message
- Allow user to navigate away (background processing)

**UI Considerations**:

```typescript
// Show progress during upload
const [uploadProgress, setUploadProgress] = useState(0);
const [processingStatus, setProcessingStatus] = useState('idle');

// Upload stages:
// 1. "Uploading video..." (0-70%)
// 2. "Processing video..." (70-100%)
// 3. "Publishing post..."
```

### 4. Error Handling

Common video upload errors:

- File size too large
- Unsupported format
- Network timeout
- Processing failed

**Solution**: Provide clear error messages

```typescript
if (videoBuffer.length > 5 * 1024 * 1024 * 1024) {
  // 5GB
  throw new Error('Video file too large. Maximum size: 5GB');
}

if (!isSuppoortedVideoFormat(videoUrl)) {
  throw new Error('Unsupported video format. Supported: MP4, MOV, AVI, FLV, MPEG, WMV');
}
```

---

## Testing Checklist

When implementing video support, test:

- [ ] Upload small video (< 10MB)
- [ ] Upload large video (100MB+)
- [ ] Upload video in different formats (MP4, MOV, etc.)
- [ ] Test video processing timeout
- [ ] Test network interruption during upload
- [ ] Test video post on LinkedIn feed
- [ ] Test video playback on mobile
- [ ] Test with multiple videos in queue
- [ ] Test cancellation during upload
- [ ] Test error messages display correctly

---

## Comparison: Images vs Videos

| Feature            | Images      | Videos              |
| ------------------ | ----------- | ------------------- |
| Upload Time        | < 1 second  | 5-60 seconds        |
| Processing Time    | Immediate   | 10-120 seconds      |
| Max File Size      | ~10MB       | 5GB                 |
| Max Count Per Post | 20          | 1                   |
| Formats            | JPEG, PNG   | MP4, MOV, AVI, etc. |
| User Complexity    | Low         | Medium              |
| Implementation     | ✅ Complete | ⏳ Pending          |

---

## Recommendation

**Implement video support in Phase 2.2 AFTER**:

1. ✅ Phase 2.1 (images) is tested with real LinkedIn accounts
2. ✅ Image upload is proven stable
3. ✅ User feedback on image quality/performance
4. ⏳ User requests video support

**Why wait?**

- Images cover 80% of use cases
- Videos add complexity (timeouts, processing, large files)
- Better to perfect image upload first
- Can gauge user demand before investing time

**Priority**: Medium
**Effort**: ~4-6 hours (upload logic + UI + testing)
**Risk**: Medium (large files, timeouts, processing delays)

---

## Future Enhancements (Phase 3+)

- **Video Thumbnails**: Custom thumbnail selection
- **Video Captions**: Upload `.srt` or `.vtt` caption files
- **Video Trimming**: Client-side video editing before upload
- **Compression**: Auto-compress large videos
- **Progress Tracking**: Real-time upload progress bar
- **Background Upload**: Upload while user navigates away
- **Retry Logic**: Auto-retry on network failures

---

## Sources

- [LinkedIn Videos API Documentation](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api?view=li-lms-2025-11)
- [LinkedIn Posts API Documentation](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api?view=li-lms-2025-11)
- [LinkedIn Assets API Documentation](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/vector-asset-api?view=li-lms-2025-11)

---

**Created**: 2025-12-31
**Status**: Research Complete, Implementation Pending
**Next Step**: Test Phase 2.1 (images) before implementing videos
